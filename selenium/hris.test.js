const http = require('node:http');
const https = require('node:https');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const {
    Builder,
    Browser,
    By,
    until
} = require('selenium-webdriver');

describe('HRIS Complete Test Suite', function () {
    this.timeout(120000);

    const baseUrl = (
        process.env.HRIS_BASE_URL || 'http://localhost:8000'
    ).replace(/\/+$/, '');

    const projectRoot = path.resolve(__dirname, '..');

    const testUsername = process.env.HRIS_TEST_USERNAME || 'brandon';
    const testPassword = process.env.HRIS_TEST_PASSWORD || 'brandon123';

    let driver;

    const excludedDirectories = new Set([
        '.git',
        '.github',
        '.vscode',
        'node_modules',
        'vendor',
        'cache',
        'storage',
        'uploads',
        'coverage',
        'dist',
        'build',
        'selenium',
        'config',
        'database',
        'monitoring',
        'tests',
        'test'
    ]);

    // Discover project files recursively.
    function walkFiles(directory, files = []) {
        if (!fs.existsSync(directory)) {
            return files;
        }

        for (const entry of fs.readdirSync(directory, {
            withFileTypes: true
        })) {
            if (entry.isDirectory()) {
                if (!excludedDirectories.has(entry.name.toLowerCase())) {
                    walkFiles(path.join(directory, entry.name), files);
                }
            } else if (entry.isFile()) {
                files.push(path.join(directory, entry.name));
            }
        }

        return files;
    }

    // Identify PHP application pages.
    function isPhpPage(filePath) {
        const relativePath = path
            .relative(projectRoot, filePath)
            .replace(/\\/g, '/')
            .toLowerCase();

        if (!relativePath.endsWith('.php')) {
            return false;
        }

        return !/(^|\/)(config|database|includes|partials|components|templates|migrations|seeds|monitoring)(\/|$)/i
            .test(relativePath);
    }

    // Get all discovered PHP pages.
    function getPhpPages() {
        return walkFiles(projectRoot)
            .filter(isPhpPage)
            .map(file => path
                .relative(projectRoot, file)
                .replace(/\\/g, '/'));
    }

    // Get all public assets.
    function getPublicAssets() {
        const allowedExtensions = [
            '.css',
            '.js',
            '.jpg',
            '.jpeg',
            '.png',
            '.gif',
            '.svg',
            '.ico',
            '.webp',
            '.woff',
            '.woff2',
            '.ttf',
            '.eot',
            '.json',
            '.xml'
        ];

        return walkFiles(projectRoot)
            .filter(file => {
                const relativeLower = path
                    .relative(projectRoot, file)
                    .replace(/\\/g, '/')
                    .toLowerCase();

                if (/(^|\/)(config|database|monitoring|vendor|node_modules)(\/|$)/.test(relativeLower)) {
                    return false;
                }

                const extension = path.extname(file).toLowerCase();
                return allowedExtensions.includes(extension);
            })
            .map(file => path
                .relative(projectRoot, file)
                .replace(/\\/g, '/'));
    }

    // Construct application URLs safely.
    function setUrlPath(url, relativePath) {
        const encodedPath = relativePath
            .split('/')
            .map(segment => encodeURIComponent(segment))
            .join('/');

        return `${url}/${encodedPath}`;
    }

    // Check HTTP response status.
    function requestStatus(relativePath) {
        const url = new URL(setUrlPath(baseUrl, relativePath));
        const request = url.protocol === 'https:' ? https : http;

        return new Promise((resolve, reject) => {
            const req = request.get(
                url,
                { timeout: 10000 },
                response => {
                    const status = response.statusCode || 0;
                    response.resume();
                    resolve(status);
                }
            );

            req.on('timeout', () => {
                req.destroy(
                    new Error(`Request timed out: ${relativePath}`)
                );
            });

            req.on('error', reject);
        });
    }

    // Find the first available element.
    async function findFirstElement(locators, timeout = 10000) {
        for (const locator of locators) {
            try {
                const element = await driver.wait(
                    until.elementLocated(locator),
                    timeout
                );

                if (await element.isDisplayed()) {
                    return element;
                }
            } catch {
                // Try the next selector.
            }
        }

        return null;
    }

    // Login helper.
    async function login(
        username = testUsername,
        password = testPassword
    ) {
        await driver.manage().deleteAllCookies();

        await driver.get(
            setUrlPath(baseUrl, 'authentication/login.php')
        );

        const identifier = await findFirstElement([
            By.id('identifier'),
            By.name('identifier'),
            By.name('username'),
            By.name('email'),
            By.css('input[type="email"], input[name*="user"]')
        ]);

        const passwordField = await findFirstElement([
            By.id('password'),
            By.name('password'),
            By.css('input[type="password"]')
        ]);

        assert.ok(identifier, 'Login username field was not found');
        assert.ok(passwordField, 'Login password field was not found');

        await identifier.clear();
        await identifier.sendKeys(username);

        await passwordField.clear();
        await passwordField.sendKeys(password);

        const submitButton = await findFirstElement([
            By.css('button[type="submit"]'),
            By.css('input[type="submit"]'),
            By.name('submit'),
            By.id('login')
        ]);

        assert.ok(submitButton, 'Login submit button was not found');

        await submitButton.click();
    }

    // Wait for successful login navigation.
    async function waitForLoginResult(timeout = 20000) {
        await driver.wait(async function () {
            const url = (await driver.getCurrentUrl()).toLowerCase();
            return !url.includes('/login.php') && !url.endsWith('/authentication/');
        }, timeout, 'Timed out waiting for redirect away from login page');
    }

    // Check for PHP/server errors.
    function assertNoServerErrors(pageSource, pageName) {
        assert.doesNotMatch(
            pageSource,
            /Fatal error|Parse error|SQLSTATE|Uncaught Exception|Undefined index|Undefined variable/i,
            `Server error found on ${pageName}`
        );
    }

    // Start Selenium browser.
    before(async function () {
        const options = new (require('selenium-webdriver/chrome')).Options();

        if (process.env.CI || process.env.HEADLESS === 'true') {
            options.addArguments('--headless=new');
        }

        options.addArguments(
            '--window-size=1440,900',
            '--disable-dev-shm-usage',
            '--no-sandbox'
        );

        driver = await new Builder()
            .forBrowser(Browser.CHROME)
            .setChromeOptions(options)
            .build();

        await driver.manage().setTimeouts({
            implicit: 5000,
            pageLoad: 15000,
            script: 15000
        });
    });

    // Close Selenium browser.
    after(async function () {
        if (driver) {
            try {
                await driver.manage().deleteAllCookies();
                await driver.quit();
            } finally {
                driver = null;
            }
        }
    });

    // TEST 1: Login page availability.
    it('should serve the login page', async function () {
        await driver.get(setUrlPath(baseUrl, 'authentication/login.php'));

        const identifier = await findFirstElement([
            By.id('identifier'),
            By.name('identifier'),
            By.name('username'),
            By.name('email')
        ]);

        const passwordField = await findFirstElement([
            By.id('password'),
            By.name('password'),
            By.css('input[type="password"]')
        ]);

        assert.ok(identifier, 'Identifier field is missing');
        assert.ok(passwordField, 'Password field is missing');

        const pageSource = await driver.getPageSource();
        assertNoServerErrors(pageSource, 'Login page');
    });

    // TEST 2: Login controls.
    it('should display all required login controls', async function () {
        await driver.get(setUrlPath(baseUrl, 'authentication/login.php'));

        const identifier = await findFirstElement([
            By.id('identifier'),
            By.name('identifier'),
            By.name('username'),
            By.name('email')
        ]);

        const passwordField = await findFirstElement([
            By.id('password'),
            By.name('password'),
            By.css('input[type="password"]')
        ]);

        const submitButton = await findFirstElement([
            By.css('button[type="submit"]'),
            By.css('input[type="submit"]'),
            By.name('submit')
        ]);

        assert.ok(identifier, 'Identifier field is missing');
        assert.ok(passwordField, 'Password field is missing');
        assert.ok(submitButton, 'Submit button is missing');

        assert.equal(await identifier.isDisplayed(), true);
        assert.equal(await passwordField.isDisplayed(), true);
        assert.equal(await submitButton.isDisplayed(), true);
    });

    // TEST 3: Invalid login credentials.
    it('should reject invalid credentials', async function () {
        await login(
            `invalid-user-${Date.now()}@example.com`,
            'InvalidPassword123!'
        );

        await driver.sleep(1500);

        const url = (await driver.getCurrentUrl()).toLowerCase();
        const pageSource = await driver.getPageSource();

        assert.ok(
            url.includes('/login.php') ||
            url.includes('/authentication/') ||
            /invalid|incorrect|failed|wrong/i.test(pageSource),
            `Invalid credentials unexpectedly reached ${url}`
        );
    });

    // TEST 4: Valid employee login & dashboard load.
    it('should load the employee dashboard', async function () {
        await login();
        await waitForLoginResult();

        await driver.get(setUrlPath(baseUrl, 'employee/dashboard.php'));

        await driver.wait(
            until.elementLocated(By.css('main, #main, #content, .container, body')),
            10000
        );

        const pageSource = await driver.getPageSource();
        assertNoServerErrors(pageSource, 'Employee dashboard');

        assert.doesNotMatch(
            await driver.getCurrentUrl(),
            /authentication\/login\.php/i,
            'Dashboard redirected to login'
        );
    });

    // TEST 5: Discover and test PHP pages.
    it('should load every discovered PHP page without server errors', async function () {
        this.timeout(300000);

        await login();
        await waitForLoginResult();

        const phpPages = getPhpPages();
        assert.ok(phpPages.length > 0, 'No PHP pages were discovered');

        for (const relativePath of phpPages) {
            await driver.get(setUrlPath(baseUrl, relativePath));
            await driver.sleep(150);

            const pageSource = await driver.getPageSource();
            const url = await driver.getCurrentUrl();

            assertNoServerErrors(pageSource, relativePath);
            assert.doesNotMatch(
                url,
                /page[_-]?not[_-]?found|404/i,
                `Page not found: ${relativePath}`
            );
        }
    });

    // TEST 6: Public asset availability.
    it('should serve every discovered public asset', async function () {
        this.timeout(180000);

        const assets = getPublicAssets();
        assert.ok(assets.length > 0, 'No public assets were discovered');

        for (const relativePath of assets) {
            const status = await requestStatus(relativePath);
            assert.ok(
                status >= 200 && status < 400,
                `Asset returned HTTP ${status}: ${relativePath}`
            );
        }
    });

    // TEST 7: Dashboard internal links.
    it('should test unique internal links on the dashboard', async function () {
        this.timeout(300000);

        await login();
        await waitForLoginResult();

        await driver.get(setUrlPath(baseUrl, 'employee/dashboard.php'));

        const links = await driver.findElements(By.css('a[href]'));

        const hrefs = await Promise.all(
            links.map(async link => {
                try {
                    return await link.getAttribute('href');
                } catch {
                    return null;
                }
            })
        );

        const visited = new Set();
        let checked = 0;

        for (const href of hrefs) {
            if (!href || visited.has(href)) {
                continue;
            }

            visited.add(href);

            let url;
            try {
                url = new URL(href);
            } catch {
                continue;
            }

            if (url.origin !== new URL(baseUrl).origin) {
                continue;
            }

            if (/\/logout/i.test(url.pathname)) {
                continue;
            }

            await driver.get(url.href);
            await driver.sleep(150);

            const pageSource = await driver.getPageSource();
            assertNoServerErrors(pageSource, url.href);

            checked++;
        }

        assert.ok(checked > 0, 'No internal dashboard links were found');
    });
});