<?php
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Employee HRIS · API Reference</title>

    <!-- Apply the saved theme before first paint so the page never flashes the wrong colours. -->
    <script>
        (function () {
            try {
                var t = localStorage.getItem('hris-docs-theme');
                if (t === 'light' || t === 'dark') document.documentElement.setAttribute('data-theme', t);
            } catch (e) { /* storage blocked: stay on the default theme */ }
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;700&display=swap">
    <!-- Pinned (the old "@5" floated to whatever 5.x was newest). -->
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui.css">

    <style>
        /* =====================================================================
           1. Design tokens (dark navy by default, light via the toggle)
           ===================================================================== */
        :root {
            --bg: #0a0f1f;
            --bg2: #0e1530;
            --card: #121a38;
            --card2: #18224a;
            --line: #222d57;
            --text: #e7eafa;
            --muted: #8f9bc2;
            --accent: #7c8cff;
            --accent-strong: #4763ff;
            --code: #080d1e;
            --code-text: #dbe2ff;
            --get: #4aa8ff;
            --post: #3ddc97;
            --put: #ffb454;
            --patch: #b794f6;
            --delete: #ff6b7a;
            --ok: #3ddc97;
            --warn: #ffb454;
            --bad: #ff6b7a;
            --info: #4aa8ff;
            --shadow: 0 10px 30px rgba(0, 0, 0, .35);
            color-scheme: dark;
        }

        [data-theme="light"] {
            --bg: #f4f6fd;
            --bg2: #ffffff;
            --card: #ffffff;
            --card2: #f0f3ff;
            --line: #dfe4f5;
            --text: #1b2140;
            --muted: #5f6c96;
            --accent: #4763ff;
            --accent-strong: #3550ee;
            --code: #0f1530;
            --code-text: #dbe2ff;
            --get: #1c7ed6;
            --post: #12a36b;
            --put: #d9822b;
            --patch: #7950f2;
            --delete: #e03131;
            --ok: #12a36b;
            --warn: #c77700;
            --bad: #d6303d;
            --info: #1c7ed6;
            --shadow: 0 8px 24px rgba(30, 40, 90, .10);
            color-scheme: light;
        }

        /* =====================================================================
           2. Page shell: top bar, sidebar, content
           ===================================================================== */
        * { scrollbar-width: thin; scrollbar-color: var(--line) transparent; }
        [hidden] { display: none !important; }
        html { scroll-behavior: smooth; }

        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        body::before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            background:
                radial-gradient(900px 400px at 85% -5%, rgba(124, 140, 255, .16), transparent 60%),
                radial-gradient(700px 400px at 0% 10%, rgba(61, 220, 151, .07), transparent 60%);
        }

        ::selection { background: rgba(124, 140, 255, .35); }

        .topbar {
            position: sticky;
            top: 0;
            z-index: 60;
            height: 60px;
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 0 20px;
            background: var(--bg);
            background: color-mix(in srgb, var(--bg) 82%, transparent);
            -webkit-backdrop-filter: blur(12px);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--line);
        }

        .brand { display: flex; align-items: center; gap: 12px; text-decoration: none; color: var(--text); }
        .brand b { display: block; font-size: 15px; line-height: 1.15; }
        .brand small { display: block; font-size: 11.5px; color: var(--muted); }
        .logo {
            width: 34px; height: 34px; border-radius: 10px;
            display: grid; place-items: center;
            font-weight: 800; font-size: 15px; color: #fff;
            background: linear-gradient(135deg, #7c8cff, #4763ff 55%, #3ddc97);
            box-shadow: 0 6px 18px rgba(71, 99, 255, .45);
        }
        .grow { flex: 1; }

        .top-link, .icon-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            height: 36px; padding: 0 14px;
            border: 1px solid var(--line); border-radius: 10px;
            background: var(--card); color: var(--text);
            font: 600 13px Inter, sans-serif; text-decoration: none; cursor: pointer;
            transition: border-color .15s, background .15s;
        }
        .top-link:hover, .icon-btn:hover { border-color: var(--accent); background: var(--card2); }
        .icon-btn { width: 36px; padding: 0; font-size: 16px; }
        #nav-toggle { display: none; }

        .layout { display: grid; grid-template-columns: 310px minmax(0, 1fr); max-width: 1760px; margin: 0 auto; }

        .sidebar {
            position: sticky; top: 60px;
            height: calc(100vh - 60px);
            overflow-y: auto;
            padding: 20px 16px 40px;
            border-right: 1px solid var(--line);
        }

        .content { padding: 28px 36px 90px; min-width: 0; }

        /* ---- sidebar: search ---- */
        .sb-search { position: relative; margin-bottom: 8px; }
        .sb-search input {
            width: 100%; box-sizing: border-box;
            padding: 10px 40px 10px 36px;
            border: 1px solid var(--line); border-radius: 12px;
            background: var(--card); color: var(--text);
            font: 500 13.5px Inter, sans-serif; outline: none;
        }
        .sb-search input::placeholder { color: var(--muted); }
        .sb-search input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(124, 140, 255, .22); }
        .sb-search .ico { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--muted); font-size: 15px; pointer-events: none; }
        .sb-search kbd {
            position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
            font: 600 11px "JetBrains Mono", monospace; color: var(--muted);
            border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; pointer-events: none;
        }

        /* ---- sidebar: group list ---- */
        .sb-group {
            margin: 20px 0 6px; padding: 0 10px;
            font-size: 11px; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; color: var(--muted);
        }
        .sb-item {
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
            width: 100%; text-align: left; padding: 8px 10px;
            border: 0; border-radius: 9px; background: transparent; color: var(--text);
            font: 500 13.5px Inter, sans-serif; cursor: pointer;
        }
        .sb-item:hover { background: var(--card2); }
        .sb-item .n {
            font: 500 11px "JetBrains Mono", monospace; color: var(--muted);
            background: var(--card); border: 1px solid var(--line); border-radius: 999px; padding: 1px 8px; flex: none;
        }
        .sb-item.warn { color: var(--warn); }

        /* ---- sidebar: search results ---- */
        .sb-hit {
            display: grid; grid-template-columns: 46px 1fr; gap: 4px 10px; align-items: start;
            width: 100%; text-align: left; padding: 9px 10px;
            border: 0; border-radius: 10px; background: transparent; color: var(--text); cursor: pointer;
        }
        .sb-hit:hover, .sb-hit:focus-visible { background: var(--card2); outline: none; }
        .sb-hit .p { font: 500 12px "JetBrains Mono", monospace; word-break: break-all; }
        .sb-hit .s { grid-column: 2; font: 400 12.5px Inter, sans-serif; color: var(--muted); }
        .sb-empty { padding: 10px; color: var(--muted); font-size: 13px; }

        .mp {
            font: 700 10px "JetBrains Mono", monospace; text-transform: uppercase; text-align: center;
            padding: 3px 0; border-radius: 5px; color: #071022;
        }
        .mp-get { background: var(--get); } .mp-post { background: var(--post); } .mp-put { background: var(--put); }
        .mp-patch { background: var(--patch); } .mp-delete { background: var(--delete); }

        /* =====================================================================
           3. Hero, quick-start cards, toolbar
           ===================================================================== */
        .hero {
            position: relative; overflow: hidden;
            border: 1px solid var(--line); border-radius: 20px; padding: 32px 34px;
            background:
                radial-gradient(700px 260px at 100% 0%, rgba(124, 140, 255, .22), transparent 65%),
                linear-gradient(180deg, var(--card), var(--bg2));
            box-shadow: var(--shadow);
        }
        .eyebrow {
            display: inline-flex; align-items: center; gap: 8px; margin-bottom: 14px;
            padding: 4px 12px; border-radius: 999px;
            border: 1px solid var(--line); background: var(--card2);
            font: 600 12px Inter, sans-serif; color: var(--muted);
        }
        .eyebrow i { width: 7px; height: 7px; border-radius: 50%; background: var(--ok); box-shadow: 0 0 0 3px rgba(61, 220, 151, .2); }
        .hero h1 { margin: 0 0 10px; font-size: 36px; letter-spacing: -.025em; line-height: 1.1; }
        .hero h1 span {
            background: linear-gradient(90deg, #8fa0ff, #4763ff 50%, #3ddc97);
            -webkit-background-clip: text; background-clip: text; color: transparent;
        }
        .hero p { margin: 0; max-width: 740px; color: var(--muted); font-size: 15.5px; line-height: 1.65; }
        .stats { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px; }
        .stat {
            display: flex; align-items: baseline; gap: 8px; padding: 8px 14px;
            border: 1px solid var(--line); border-radius: 12px; background: var(--card);
        }
        .stat b { font-size: 20px; letter-spacing: -.01em; }
        .stat span { font-size: 12.5px; color: var(--muted); }

        .steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin: 18px 0 6px; }
        .step {
            display: flex; flex-direction: column; align-items: flex-start;
            border: 1px solid var(--line); border-radius: 16px; padding: 18px 20px; background: var(--card);
        }
        .step .num {
            width: 28px; height: 28px; border-radius: 9px; display: grid; place-items: center;
            font: 700 13px "JetBrains Mono", monospace; color: #fff; background: var(--accent-strong);
        }
        .step h3 { margin: 12px 0 4px; font-size: 15px; }
        .step p { margin: 0 0 12px; color: var(--muted); font-size: 13.5px; line-height: 1.55; flex: 1; }
        .step .go {
            display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px;
            border: 1px solid var(--line); border-radius: 9px; background: var(--card2); color: var(--text);
            font: 600 12.5px Inter, sans-serif; text-decoration: none; cursor: pointer;
        }
        .step .go:hover { border-color: var(--accent); }
        .step.warn {
            border-color: color-mix(in srgb, var(--warn) 45%, var(--line));
            background: linear-gradient(180deg, color-mix(in srgb, var(--warn) 10%, var(--card)), var(--card));
        }
        .step.warn .num { background: var(--warn); color: #1d1300; }

        .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 26px 0 14px; }
        .toolbar .lbl { font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); margin-right: 4px; }
        .toolbar .sep { flex: 1; }
        .chip {
            cursor: pointer; border: 1px solid var(--line); background: var(--card); color: var(--text);
            border-radius: 999px; padding: 6px 13px; font: 600 12px "JetBrains Mono", monospace;
            transition: opacity .15s, border-color .15s;
        }
        .chip:hover { border-color: var(--accent); }
        .chip i { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 7px; }
        .chip.m-get i { background: var(--get); } .chip.m-post i { background: var(--post); } .chip.m-put i { background: var(--put); }
        .chip.m-patch i { background: var(--patch); } .chip.m-delete i { background: var(--delete); }
        .chip.off { opacity: .4; text-decoration: line-through; }
        .chip.plain { font-family: Inter, sans-serif; }

        body.hide-get .swagger-ui .opblock-get,
        body.hide-post .swagger-ui .opblock-post,
        body.hide-put .swagger-ui .opblock-put,
        body.hide-patch .swagger-ui .opblock-patch,
        body.hide-delete .swagger-ui .opblock-delete { display: none; }

        /* =====================================================================
           4. Swagger UI re-skin
           ===================================================================== */
        .swagger-ui { font-family: Inter, system-ui, sans-serif; color: var(--text); }
        .swagger-ui .wrapper { max-width: none; padding: 0; }
        .swagger-ui .info hgroup.main { display: none; }
        .swagger-ui .info { margin: 0; }

        /* ---- Guide card (the OpenAPI "info" description) ---- */
        .swagger-ui .information-container {
            position: relative;
            background: var(--card); border: 1px solid var(--line); border-radius: 16px;
            padding: 6px 28px 16px; margin: 0 0 16px;
        }
        .swagger-ui .information-container::before {
            content: "GUIDE";
            display: inline-block; margin-top: 18px; padding: 3px 10px; border-radius: 999px;
            font: 700 10.5px Inter, sans-serif; letter-spacing: .12em; color: var(--accent);
            background: color-mix(in srgb, var(--accent) 14%, transparent);
        }

        /* ---- Markdown inside descriptions ---- */
        .swagger-ui .markdown p, .swagger-ui .markdown li,
        .swagger-ui .renderedMarkdown p, .swagger-ui .renderedMarkdown li,
        .swagger-ui .info li, .swagger-ui .info p {
            color: var(--text); font-family: Inter, sans-serif; font-size: 14px; line-height: 1.7;
        }
        .swagger-ui .renderedMarkdown h1, .swagger-ui .renderedMarkdown h2, .swagger-ui .renderedMarkdown h3 {
            color: var(--text); font-family: Inter, sans-serif; letter-spacing: -.01em; margin: 26px 0 8px;
        }
        .swagger-ui .renderedMarkdown h2 { font-size: 19px; padding-left: 12px; border-left: 4px solid var(--accent); }
        .swagger-ui .markdown a, .swagger-ui .renderedMarkdown a, .swagger-ui .info a { color: var(--accent); }
        .swagger-ui .markdown code, .swagger-ui .renderedMarkdown code {
            background: color-mix(in srgb, var(--accent) 14%, transparent) !important;
            color: var(--accent) !important;
            padding: 2px 6px; border-radius: 6px;
            font: 500 .88em "JetBrains Mono", monospace;
        }
        .swagger-ui .markdown table, .swagger-ui .renderedMarkdown table {
            width: 100%; font-size: 13px; margin: 12px 0;
            border-collapse: separate; border-spacing: 0;
            border: 1px solid var(--line); border-radius: 12px; overflow: hidden;
        }
        .swagger-ui .markdown th, .swagger-ui .renderedMarkdown th {
            background: var(--card2); color: var(--text); text-align: left; padding: 10px 14px;
            border: 0; border-bottom: 1px solid var(--line);
        }
        .swagger-ui .markdown td, .swagger-ui .renderedMarkdown td {
            color: var(--text); padding: 10px 14px; vertical-align: top; border: 0; border-top: 1px solid var(--line);
        }
        .swagger-ui .markdown tr:first-child td, .swagger-ui .renderedMarkdown tr:first-child td { border-top: 0; }
        .swagger-ui .markdown blockquote, .swagger-ui .renderedMarkdown blockquote {
            margin: 18px 0; padding: 12px 18px;
            border: 0; border-left: 4px solid var(--warn); border-radius: 10px;
            background: color-mix(in srgb, var(--warn) 10%, transparent);
        }
        .swagger-ui .renderedMarkdown blockquote p { margin: 4px 0; }

        /* ---- Authorize / server bar ---- */
        .swagger-ui .scheme-container {
            background: var(--card); box-shadow: none; border: 1px solid var(--line); border-radius: 14px;
            margin: 0 0 16px; padding: 14px 20px;
        }
        .swagger-ui .scheme-container label, .swagger-ui .servers > label { color: var(--text); }
        .swagger-ui label, .swagger-ui .opblock-section-header label { color: var(--text); font-family: Inter, sans-serif; }

        /* ---- Tag groups become cards ---- */
        .swagger-ui .opblock-tag-section {
            background: var(--card); border: 1px solid var(--line); border-radius: 16px;
            margin: 0 0 12px; overflow: hidden;
        }
        .swagger-ui .opblock-tag {
            margin: 0; padding: 16px 20px; border-bottom: 0;
            color: var(--text); font: 600 16px Inter, sans-serif; transition: background .15s;
            scroll-margin-top: 76px;
        }
        .swagger-ui .opblock-tag:hover { background: var(--card2); }
        .swagger-ui .opblock-tag small, .swagger-ui .opblock-tag small p {
            color: var(--muted); font: 400 13px/1.5 Inter, sans-serif;
        }
        .swagger-ui .opblock-tag-section.is-open > .opblock-tag { border-bottom: 1px solid var(--line); }
        .swagger-ui .opblock-tag-section .operation-tag-content { padding: 14px 16px 6px; }
        .swagger-ui .opblock-tag[data-tag^="Legacy"] { box-shadow: inset 4px 0 0 var(--warn); }
        .swagger-ui .opblock-tag svg, .swagger-ui svg.arrow,
        .swagger-ui .expand-methods svg, .swagger-ui .expand-operation svg { fill: var(--muted); }

        /* ---- Individual endpoints ---- */
        .swagger-ui .opblock {
            border-radius: 12px; margin: 0 0 10px; box-shadow: none; border-width: 1px; border-style: solid;
            scroll-margin-top: 76px;
        }
        .swagger-ui .opblock.opblock-get { background: color-mix(in srgb, var(--get) 7%, var(--card)); border-color: color-mix(in srgb, var(--get) 40%, var(--line)); }
        .swagger-ui .opblock.opblock-post { background: color-mix(in srgb, var(--post) 7%, var(--card)); border-color: color-mix(in srgb, var(--post) 40%, var(--line)); }
        .swagger-ui .opblock.opblock-put { background: color-mix(in srgb, var(--put) 7%, var(--card)); border-color: color-mix(in srgb, var(--put) 40%, var(--line)); }
        .swagger-ui .opblock.opblock-patch { background: color-mix(in srgb, var(--patch) 7%, var(--card)); border-color: color-mix(in srgb, var(--patch) 40%, var(--line)); }
        .swagger-ui .opblock.opblock-delete { background: color-mix(in srgb, var(--delete) 7%, var(--card)); border-color: color-mix(in srgb, var(--delete) 40%, var(--line)); }
        .swagger-ui .opblock.opblock-get .opblock-summary-method { background: var(--get); }
        .swagger-ui .opblock.opblock-post .opblock-summary-method { background: var(--post); }
        .swagger-ui .opblock.opblock-put .opblock-summary-method { background: var(--put); }
        .swagger-ui .opblock.opblock-patch .opblock-summary-method { background: var(--patch); }
        .swagger-ui .opblock.opblock-delete .opblock-summary-method { background: var(--delete); }
        .swagger-ui .opblock .opblock-summary { padding: 8px 12px; border-bottom: 0; }
        .swagger-ui .opblock.is-open .opblock-summary { border-bottom: 1px solid var(--line); }
        .swagger-ui .opblock .opblock-summary-method {
            min-width: 72px; padding: 6px 0; border-radius: 8px;
            font: 700 12px "JetBrains Mono", monospace; color: #071022; text-shadow: none;
        }
        .swagger-ui .opblock .opblock-summary-path { font: 500 13.5px "JetBrains Mono", monospace; color: var(--text); }
        .swagger-ui .opblock .opblock-summary-description { font: 500 13.5px Inter, sans-serif; color: var(--muted); text-align: left; }
        .swagger-ui .opblock .opblock-section-header { background: var(--card2); box-shadow: none; border-bottom: 1px solid var(--line); }
        .swagger-ui .opblock .opblock-section-header h4, .swagger-ui .opblock-title_normal,
        .swagger-ui .opblock-title_normal h4 { color: var(--text); font-family: Inter, sans-serif; }
        .swagger-ui .opblock-description-wrapper, .swagger-ui .opblock-external-docs-wrapper,
        .swagger-ui .opblock-title_normal { color: var(--text); }
        .swagger-ui .opblock.flash { animation: hris-flash 1.6s ease-out; }
        @keyframes hris-flash { from { box-shadow: 0 0 0 3px var(--accent); } to { box-shadow: 0 0 0 0 transparent; } }

        /* ---- Access badges (added by the script at the bottom) ---- */
        .acc {
            display: inline-flex; align-items: center; gap: 6px; margin-left: 10px; padding: 2px 9px;
            border: 1px solid transparent; border-radius: 999px; vertical-align: middle; white-space: nowrap;
            font: 700 10.5px Inter, sans-serif; letter-spacing: .02em;
        }
        .acc::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .acc-ok { color: var(--ok); background: color-mix(in srgb, var(--ok) 14%, transparent); border-color: color-mix(in srgb, var(--ok) 35%, transparent); }
        .acc-warn { color: var(--warn); background: color-mix(in srgb, var(--warn) 14%, transparent); border-color: color-mix(in srgb, var(--warn) 35%, transparent); }
        .acc-bad { color: var(--bad); background: color-mix(in srgb, var(--bad) 14%, transparent); border-color: color-mix(in srgb, var(--bad) 35%, transparent); }
        .acc-info { color: var(--info); background: color-mix(in srgb, var(--info) 14%, transparent); border-color: color-mix(in srgb, var(--info) 35%, transparent); }
        .acc-outline { background: transparent; }

        /* ---- Parameters, responses, tabs ---- */
        .swagger-ui table thead tr td, .swagger-ui table thead tr th {
            color: var(--muted); border-bottom: 1px solid var(--line); font: 700 12px Inter, sans-serif;
            text-transform: uppercase; letter-spacing: .05em;
        }
        .swagger-ui table tbody tr td { color: var(--text); }
        .swagger-ui .parameters-col_description p, .swagger-ui .response-col_description p,
        .swagger-ui .response-col_status, .swagger-ui .responses-inner h4, .swagger-ui .responses-inner h5 { color: var(--text); }
        .swagger-ui .parameter__name { color: var(--text); font: 600 13px "JetBrains Mono", monospace; }
        .swagger-ui .parameter__name.required span, .swagger-ui .parameter__name.required::after { color: var(--bad); }
        .swagger-ui .parameter__type, .swagger-ui .parameter__in, .swagger-ui .parameter__extension { color: var(--muted); }
        .swagger-ui .tab li { color: var(--muted); font-family: Inter, sans-serif; }
        .swagger-ui .tab li.active, .swagger-ui .tab li button.tablinks { color: var(--text); background: none; }
        .swagger-ui .response-col_links, .swagger-ui .responses-table .response-col_description__inner p { color: var(--text); }
        .swagger-ui .opblock-body pre.microlight, .swagger-ui .highlight-code > .microlight, .swagger-ui .microlight {
            background: var(--code) !important; color: var(--code-text) !important;
            border-radius: 10px; font: 500 12.5px/1.6 "JetBrains Mono", monospace;
        }

        /* ---- Form controls and buttons ---- */
        .swagger-ui input[type=text], .swagger-ui input[type=email], .swagger-ui input[type=password],
        .swagger-ui input[type=search], .swagger-ui input[type=file], .swagger-ui textarea, .swagger-ui select {
            background-color: var(--bg2); color: var(--text); border: 1px solid var(--line); border-radius: 8px;
            font-family: Inter, sans-serif;
        }
        .swagger-ui input:focus, .swagger-ui textarea:focus, .swagger-ui select:focus { outline: none; border-color: var(--accent); }
        .swagger-ui .btn {
            border: 1px solid var(--line); border-radius: 8px; background: transparent; color: var(--text);
            box-shadow: none; font-family: Inter, sans-serif; font-weight: 600;
        }
        .swagger-ui .btn:hover { box-shadow: none; border-color: var(--accent); }
        .swagger-ui .btn.execute { background: var(--accent-strong); border-color: var(--accent-strong); color: #fff; }
        .swagger-ui .btn.try-out__btn { border-color: var(--accent); color: var(--accent); }
        .swagger-ui .btn.cancel { border-color: var(--bad); color: var(--bad); }
        .swagger-ui .btn.authorize { border-color: var(--ok); color: var(--ok); }
        .swagger-ui .btn.authorize svg { fill: var(--ok); }

        /* ---- Schemas and modal ---- */
        .swagger-ui section.models { border: 1px solid var(--line); border-radius: 16px; background: var(--card); }
        .swagger-ui section.models.is-open h4 { border-bottom: 1px solid var(--line); }
        .swagger-ui section.models h4, .swagger-ui .model-title, .swagger-ui .model { color: var(--text); font-family: Inter, sans-serif; }
        .swagger-ui section.models .model-container { background: var(--card2); border-radius: 10px; }
        .swagger-ui .model-box { background: transparent; }
        .swagger-ui .prop-type { color: var(--accent); }
        .swagger-ui .model .property.primitive { color: var(--muted); }
        .swagger-ui .dialog-ux .backdrop-ux { background: rgba(5, 8, 20, .6); }
        .swagger-ui .dialog-ux .modal-ux {
            background: var(--card); color: var(--text); border: 1px solid var(--line);
            border-radius: 16px; box-shadow: var(--shadow);
        }
        .swagger-ui .dialog-ux .modal-ux-header { border-bottom: 1px solid var(--line); }
        .swagger-ui .dialog-ux .modal-ux-header h3, .swagger-ui .dialog-ux .modal-ux-content h4,
        .swagger-ui .dialog-ux .modal-ux-content p { color: var(--text); }

        /* =====================================================================
           5. Small screens: the sidebar becomes a slide-in drawer
           ===================================================================== */
        @media (max-width: 1000px) {
            #nav-toggle { display: inline-flex; }
            .layout { display: block; }
            .sidebar {
                position: fixed; top: 60px; bottom: 0; left: 0; width: 310px; height: auto; z-index: 55;
                background: var(--bg2); transform: translateX(-102%); transition: transform .2s ease;
                box-shadow: var(--shadow);
            }
            body.nav-open .sidebar { transform: none; }
            .content { padding: 18px 16px 70px; }
            .hero { padding: 24px 20px; }
            .hero h1 { font-size: 28px; }
            .swagger-ui .information-container { padding: 4px 16px 12px; }
        }
    </style>
</head>

<body>
    <header class="topbar">
        <button id="nav-toggle" class="icon-btn" type="button" aria-label="Show or hide the endpoint list">☰</button>
        <a class="brand" href="#" onclick="window.scrollTo({ top: 0, behavior: 'smooth' }); return false;">
            <span class="logo">H</span>
            <span><b>Employee HRIS</b><small>API reference</small></span>
        </a>
        <span class="grow"></span>
        <a class="top-link" href="/authentication/login.php" target="_blank" rel="noopener">Sign in ↗</a>
        <button id="theme" class="icon-btn" type="button" aria-label="Switch between light and dark" title="Switch theme"><span id="theme-ico">☀</span></button>
    </header>

    <div class="layout">
        <aside class="sidebar" id="sidebar">
            <div class="sb-search">
                <span class="ico">⌕</span>
                <input id="sb-q" type="text" placeholder="Search endpoints…" autocomplete="off" spellcheck="false" aria-label="Search endpoints">
                <kbd>/</kbd>
            </div>
            <div id="sb-res" hidden></div>
            <nav id="sb-nav" aria-label="Endpoint groups"></nav>
        </aside>

        <main class="content">
            <section class="hero">
                <span class="eyebrow"><i></i> Live reference · version <span id="st-version">2.0.0</span></span>
                <h1>Employee HRIS <span>API reference</span></h1>
                <p>Every endpoint of the system in one place: the JSON REST API, plus every page, form handler, download and live-data endpoint of the web application. Search on the left, open an endpoint, and try it right here.</p>
                <div class="stats">
                    <div class="stat"><b id="st-total">0</b><span>endpoints</span></div>
                    <div class="stat"><b id="st-rest">0</b><span>JSON REST</span></div>
                    <div class="stat"><b id="st-groups">0</b><span>groups</span></div>
                </div>
            </section>

            <div class="steps">
                <div class="step">
                    <span class="num">1</span>
                    <h3>Sign in first</h3>
                    <p>Log in to the app in this same browser. Your session cookie is then sent with every request.</p>
                    <a class="go" href="/authentication/login.php" target="_blank" rel="noopener">Open login ↗</a>
                </div>
                <div class="step">
                    <span class="num">2</span>
                    <h3>Find an endpoint</h3>
                    <p>Type in the search box (press <b>/</b>) or pick a group in the left menu.</p>
                    <button class="go" type="button" id="focus-search">Search endpoints</button>
                </div>
                <div class="step">
                    <span class="num">3</span>
                    <h3>Try it out</h3>
                    <p>Open an endpoint, press <b>Try it out</b>, fill in the fields and press <b>Execute</b>.</p>
                </div>
                <div class="step warn">
                    <span class="num">!</span>
                    <h3>Read this first</h3>
                    <p>Pages with no login check and other problems found during the audit.</p>
                    <button class="go" type="button" id="goto-legacy">Show the list</button>
                </div>
            </div>

            <div class="toolbar">
                <span class="lbl">Show</span>
                <span id="methods"></span>
                <span class="sep"></span>
                <button class="chip plain" type="button" id="collapse-all">Collapse all</button>
            </div>

            <div id="swagger-ui"></div>
        </main>
    </div>

    <script src="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui-bundle.js"></script>
    <script>
        // Small builders to keep the spec below readable.
        const schema = (name) => ({ $ref: '#/components/schemas/' + name });
        const response = (name) => ({ $ref: '#/components/responses/' + name });

        const json = (body) => ({ 'application/json': { schema: body } });

        const jsonBody = (name, example) => ({
            required: true,
            content: { 'application/json': { schema: schema(name), example: example } }
        });

        // {"success": true, "message": "...", "data": ...}
        const ok = (description, data, extra = {}) => ({
            description: description,
            content: json({
                type: 'object',
                properties: Object.assign({
                    success: { type: 'boolean', example: true },
                    message: { type: 'string' }
                }, extra, { data: data })
            })
        });

        // {"success": true, "count": N, "data": [...]}
        const list = (description, item) => ({
            description: description,
            content: json({
                type: 'object',
                properties: {
                    success: { type: 'boolean', example: true },
                    count: { type: 'integer', example: 3 },
                    data: { type: 'array', items: schema(item) }
                }
            })
        });

        const idParam = {
            name: 'id',
            in: 'query',
            required: true,
            description: 'Employee database ID (`employees.id`)',
            schema: { type: 'integer', minimum: 1 },
            example: 1
        };

        const leaveStatusParam = {
            name: 'status',
            in: 'query',
            description: 'Only requests with this status. Omit to get all.',
            schema: { type: 'string', enum: ['Pending', 'Approved', 'Rejected', 'Cancelled'] }
        };

        const realtimeEvent = (type) => ({ type: 'string', example: type, description: 'Realtime event published to `employee:<id>` and `hr`' });

        const nullableString = (example, extra = {}) => Object.assign({ type: 'string', nullable: true, example: example }, extra);

        // =====================================================================
        // Helpers for the web endpoints (everything outside /api/)
        // =====================================================================
        // Tag names, in the order Swagger UI shows them.
        const T = {
            legacy:   'Legacy & broken (read first)',
            restEmp:  'REST · Employees',
            restLeave:'REST · Leave requests',
            restMe:   'REST · My profile',
            restMyLv: 'REST · My leave',
            restShared:'REST · Shared',
            auth:     'Auth & account setup',
            pub:      'Public',
            admUsers: 'Admin · Users & access',
            admAudit: 'Admin · Audit trail',
            admBackup:'Admin · Backups',
            hrEmp:    'HR · Employees & organisation',
            hrLeave:  'HR · Leave',
            hrAtt:    'HR · Attendance & schedules',
            hrOt:     'HR · Overtime',
            hrPay:    'HR · Payroll & benefits',
            hrRec:    'HR · Recruitment & onboarding',
            hrRep:    'HR · Dashboard, reports & promotions',
            empAtt:   'Employee portal · Attendance & overtime',
            empLeave: 'Employee portal · Leave',
            empMe:    'Employee portal · Profile, payslips & onboarding',
            empTeam:  'Employee portal · Team leader / manager rank',
            mgr:      'Manager portal (legacy role)',
            rt:       'Realtime server',
            mon:      'Monitoring'
        };

        // Error responses for the JSON REST layer.
        const ERR = { 400: 'BadRequest', 401: 'Unauthorized', 403: 'Forbidden', 404: 'NotFound', 405: 'MethodNotAllowed',
            409: 'Conflict', 413: 'TooLarge', 415: 'UnsupportedMediaType', 422: 'ValidationError', 429: 'TooManyRequests',
            500: 'ServerError', 503: 'Unavailable' };
        const errs = (...codes) => Object.fromEntries(codes.map(c => [String(c), response(ERR[c])]));

        // How each endpoint authenticates. These strings come straight from reading the code.
        const AUTH = {
            guard: 'Session is re-checked against the database on every request (`require_access`): a deactivated or re-roled account is signed out.',
            role: 'Only the role stored in the session is checked. There is **no database re-check**, so a deactivated account keeps access until its session ends.',
            user: 'Any signed-in session. No role check and no database re-check.',
            none: '**None.** Anyone who can reach the server can call this.'
        };
        const CSRF = {
            token: 'Required: hidden form field `csrf` (per-session token). A missing or wrong token returns the 403 page.',
            token2: 'Required: hidden form field `csrf_token` (a separate token used by the password pages).',
            none: '**Not enforced.** This handler has no CSRF token; protection relies only on the browser default for session cookies.',
            api: 'Same-origin check on `Origin` / `Sec-Fetch-Site` (the JSON REST layer).',
            na: 'Not applicable (read-only request).'
        };

        /** Build an operation with a standard "who / auth / csrf" header in its description. */
        const op = (tag, summary, who, auth, csrf, text, rest) => {
            const o = Object.assign({
                tags: [tag],
                summary: summary,
                description: '**Who:** ' + who + '  \n**Authentication:** ' + AUTH[auth] + '  \n**CSRF:** ' + CSRF[csrf] + (text ? '\n\n' + text : ''),
                'x-access': { who: who, authentication: auth, csrf: csrf }
            }, rest);
            if (auth === 'none') o.security = [];
            return o;
        };

        // ---- response builders -------------------------------------------------
        const htmlContent = { 'text/html': { schema: { type: 'string' } } };
        const page = (desc) => ({ description: desc || 'HTML page', content: htmlContent });
        const to = (desc, location) => ({
            description: desc,
            headers: { Location: { description: 'Where the browser is sent next', schema: { type: 'string', example: location } } }
        });
        const csv = (desc, filename, sample) => ({
            description: desc,
            headers: { 'Content-Disposition': { schema: { type: 'string', example: 'attachment; filename="' + filename + '"' } } },
            content: { 'text/csv': { schema: { type: 'string' }, example: sample } }
        });
        const NOT_SIGNED_IN = ' Also used (to `/authentication/login.php`) when the visitor is not signed in or the account is no longer valid.';
        /** Responses shared by every require_access() page. `extra` overrides / adds codes. */
        const guarded = (extra) => Object.assign({
            '302': to('Not signed in, or the account is no longer valid: sent to the login page.', '/authentication/login.php'),
            '403': page('Access denied: an HTML "403" page (role or permission not allowed, or bad CSRF token).')
        }, extra);
        /** Responses for pages that only check the session role. */
        const roleGated = (extra) => Object.assign({
            '302': to('Role not allowed: sent to `/employee/dashboard.php` (which then sends signed-out visitors to the login page).', '/employee/dashboard.php')
        }, extra);
        /** A successful POST that redirects back to a page. */
        const after = (desc, location) => to(desc + NOT_SIGNED_IN, location);

        const okJson = (description, props, example) => ({
            description: description,
            content: { 'application/json': { schema: { type: 'object', properties: props }, example: example } }
        });

        // ---- request builders --------------------------------------------------
        const qp = (name, description, sch, extra) => Object.assign({ name: name, in: 'query', description: description, schema: sch || { type: 'string' } }, extra);
        const pathp = (name, description, sch, example) => ({ name: name, in: 'path', required: true, description: description, schema: sch || { type: 'string' }, example: example });
        const ajaxHeader = { name: 'X-Requested-With', in: 'header', description: 'Send `XMLHttpRequest` to get a JSON response instead of a redirect', schema: { type: 'string', enum: ['XMLHttpRequest'] } };

        const FORM = 'application/x-www-form-urlencoded';
        const csrfField = { type: 'string', description: 'Session CSRF token (the hidden `csrf` field in the page form)' };
        const csrf2Field = { type: 'string', description: 'Session CSRF token (the hidden `csrf_token` field in the page form)' };
        const form = (props, required, example) => ({
            required: true,
            content: { [FORM]: { schema: { type: 'object', required: required || [], properties: props }, example: example } }
        });
        const csrfForm = (props, required, example) => form(
            Object.assign({ csrf: csrfField }, props), ['csrf'].concat(required || []), Object.assign({ csrf: '<session csrf token>' }, example));

        /**
         * One URL, several actions chosen by a form field (for example `form=set_salary`).
         * items = { actionName: { props, required, example, summary } }. Pick an action
         * from the "Examples" drop-down; the schema shows each variant under oneOf.
         */
        const multiForm = (field, items, withCsrf) => {
            const oneOf = [], examples = {};
            for (const name of Object.keys(items)) {
                const d = items[name];
                const props = Object.assign({}, withCsrf ? { csrf: csrfField } : {}, { [field]: { type: 'string', enum: [name] } }, d.props);
                const req = (withCsrf ? ['csrf'] : []).concat([field], d.required || []);
                oneOf.push({ title: name, type: 'object', required: req, properties: props, description: d.summary });
                examples[name] = { summary: d.summary || name, value: Object.assign({}, withCsrf ? { csrf: '<session csrf token>' } : {}, { [field]: name }, d.example || {}) };
            }
            return { required: true, content: { [FORM]: { schema: { oneOf: oneOf }, examples: examples } } };
        };

        const str = (description, extra) => Object.assign({ type: 'string', description: description }, extra);
        const int = (description, extra) => Object.assign({ type: 'integer', description: description }, extra);
        const num = (description, extra) => Object.assign({ type: 'number', description: description }, extra);
        const dt = (description) => ({ type: 'string', format: 'date', description: description });
        const idStr = (description) => ({ type: 'integer', minimum: 1, description: description });

        // =====================================================================
        // The REST API under /api/ (unchanged definitions; only the tag names are new)
        // =====================================================================
        const restPaths = {
                    // ------------------------------------------------------------
                    // HR & Admin: Employees
                    // ------------------------------------------------------------
                    '/api/employees.php': {
                        get: {
                            tags: [T.restEmp],
                            summary: 'List employees',
                            description: '`hr` and `admin` get everyone. A `manager` gets only their own team. An `employee` gets 403.',
                            parameters: [{
                                    name: 'q',
                                    in: 'query',
                                    description: 'Search by employee ID, name, or email',
                                    schema: {
                                        type: 'string'
                                    }
                                },
                                {
                                    name: 'sort_by',
                                    in: 'query',
                                    schema: {
                                        type: 'string',
                                        enum: [
                                            'employee_id',
                                            'name',
                                            'department_name',
                                            'position_title',
                                            'date_hired',
                                            'employment_status'
                                        ]
                                    }
                                },
                                {
                                    name: 'dir',
                                    in: 'query',
                                    schema: {
                                        type: 'string',
                                        enum: ['asc', 'desc'],
                                        default: 'asc'
                                    }
                                }
                            ],
                            responses: {
                                '200': list('Employees retrieved successfully', 'Employee'),
                                '400': response('BadRequest'),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '500': response('ServerError')
                            }
                        },
                        post: {
                            tags: [T.restEmp],
                            summary: 'Create an employee',
                            description: 'The employee code (`EMP-###`) is generated. Omitted fields default like the HR "Add employee" form: ' +
                                '`employment_type` = Full-time, `employment_status` = Active. ' +
                                'Create the login account separately (admin: /admin/create_user.php).',
                            requestBody: jsonBody('EmployeeCreate', {
                                first_name: 'Maria',
                                middle_name: 'Santos',
                                last_name: 'Reyes',
                                date_of_birth: '1996-03-14',
                                gender: 'Female',
                                phone: '09171234567',
                                email: 'maria.reyes@example.com',
                                address: 'Cebu City, Cebu',
                                department_id: 2,
                                position_id: 2,
                                date_hired: '2026-11-06',
                                employment_type: 'Full-time',
                                employment_status: 'Active'
                            }),
                            responses: {
                                '201': Object.assign(ok('Employee created', schema('Employee')), {
                                    headers: {
                                        Location: { description: 'URL of the new employee', schema: { type: 'string', example: '/api/employee.php?id=4' } }
                                    }
                                }),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '409': response('Conflict'),
                                '415': response('UnsupportedMediaType'),
                                '422': response('ValidationError'),
                                '500': response('ServerError')
                            }
                        }
                    },
                    '/api/employee.php': {
                        get: {
                            tags: [T.restEmp],
                            summary: 'Get employee by database ID',
                            description: '`hr` and `admin` can open any employee. A `manager` can open only someone on their team; anyone else returns 404, the same as an id that does not exist.',
                            parameters: [idParam],
                            responses: {
                                '200': ok('Employee retrieved successfully', schema('Employee')),
                                '400': response('BadRequest'),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '404': response('NotFound'),
                                '500': response('ServerError')
                            }
                        },
                        patch: {
                            tags: [T.restEmp],
                            summary: 'Update an employee',
                            description: 'Send only the fields to change. Send `null` to clear an optional field. ' +
                                '`manager_id` sets who the employee reports to: it must be an employee with an **active manager account**, and not the employee themselves. ' +
                                'This edits the employee record only. To also disable or enable their login, use `POST /api/employee_status.php`.',
                            parameters: [idParam],
                            requestBody: jsonBody('EmployeeUpdate', {
                                phone: '09179876543',
                                position_id: 4,
                                employment_type: 'Full-time'
                            }),
                            responses: {
                                '200': ok('Employee updated', schema('Employee')),
                                '400': response('BadRequest'),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '404': response('NotFound'),
                                '409': response('Conflict'),
                                '415': response('UnsupportedMediaType'),
                                '422': response('ValidationError'),
                                '500': response('ServerError')
                            }
                        }
                    },
                    '/api/employee_status.php': {
                        post: {
                            tags: [T.restEmp],
                            summary: 'Deactivate or reactivate an employee account',
                            description: '`Inactive` sets the employee to Inactive **and** disables every login linked to them, in one transaction. ' +
                                'They can no longer sign in, and any session they still have open is refused by the API. ' +
                                '`Active` reverses both. You cannot deactivate your own account.',
                            requestBody: jsonBody('EmployeeStatusChange', { id: 3, status: 'Inactive' }),
                            responses: {
                                '200': ok('Status changed', schema('EmployeeStatusResult')),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '404': response('NotFound'),
                                '409': response('Conflict'),
                                '415': response('UnsupportedMediaType'),
                                '422': response('ValidationError'),
                                '500': response('ServerError')
                            }
                        }
                    },

                    // ------------------------------------------------------------
                    // HR & Admin: Leave requests
                    // ------------------------------------------------------------
                    '/api/leave_requests.php': {
                        get: {
                            tags: [T.restLeave],
                            summary: 'List leave requests',
                            description: 'Newest first. `hr` and `admin` get every request. A `manager` gets only their team\'s requests (asking for an `employee_id` outside the team returns an empty list).',
                            parameters: [leaveStatusParam, {
                                name: 'employee_id',
                                in: 'query',
                                description: 'Only this employee\'s requests (`employees.id`)',
                                schema: { type: 'integer', minimum: 1 }
                            }],
                            responses: {
                                '200': list('Leave requests retrieved', 'LeaveRequest'),
                                '400': response('BadRequest'),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '500': response('ServerError')
                            }
                        }
                    },
                    '/api/leave_request_action.php': {
                        post: {
                            tags: [T.restLeave],
                            summary: 'Approve or reject a leave request',
                            description: 'Only Pending requests can be reviewed. Approving deducts the days from the employee\'s leave balance ' +
                                'and fails with 422 when the balance is too low. Publishes `leave.approved` or `leave.rejected` in realtime. ' +
                                'A `manager` can review only requests from their own team; any other request returns 404.',
                            requestBody: jsonBody('LeaveReview', { id: 1, action: 'approve' }),
                            responses: {
                                '200': ok('Request reviewed', schema('LeaveRequest'), {
                                    realtime_event: realtimeEvent('leave.approved')
                                }),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '404': response('NotFound'),
                                '409': response('Conflict'),
                                '415': response('UnsupportedMediaType'),
                                '422': response('ValidationError'),
                                '500': response('ServerError')
                            }
                        }
                    },

                    // ------------------------------------------------------------
                    // Employee: My profile
                    // ------------------------------------------------------------
                    '/api/me/profile.php': {
                        get: {
                            tags: [T.restMe],
                            summary: 'Get my profile',
                            responses: {
                                '200': ok('Profile retrieved', schema('Profile')),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '500': response('ServerError')
                            }
                        },
                        patch: {
                            tags: [T.restMe],
                            summary: 'Update my phone and/or address',
                            description: 'Employees can only change `phone` and `address`. Sending any HR-managed field ' +
                                '(name, email, department, position, status, ...) returns 403.',
                            requestBody: jsonBody('ProfileUpdate', { phone: '09171234599', address: 'Mandaue City, Cebu' }),
                            responses: {
                                '200': ok('Profile updated', schema('Profile')),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '415': response('UnsupportedMediaType'),
                                '422': response('ValidationError'),
                                '500': response('ServerError')
                            }
                        }
                    },
                    '/api/me/avatar.php': {
                        post: {
                            tags: [T.restMe],
                            summary: 'Upload my profile photo',
                            description: 'JPG, PNG, GIF or WEBP, at most 3 MB. Replaces the previous photo.',
                            requestBody: {
                                required: true,
                                content: {
                                    'multipart/form-data': {
                                        schema: {
                                            type: 'object',
                                            required: ['avatar'],
                                            properties: {
                                                avatar: { type: 'string', format: 'binary' }
                                            }
                                        }
                                    }
                                }
                            },
                            responses: {
                                '200': ok('Photo updated', {
                                    type: 'object',
                                    properties: { avatar_url: { type: 'string', example: '/uploads/avatars/emp_1_3f9a1c2b7d4e.png?v=1762400000' } }
                                }),
                                '400': response('BadRequest'),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '413': response('TooLarge'),
                                '415': response('UnsupportedMediaType'),
                                '500': response('ServerError')
                            }
                        }
                    },
                    '/api/me/password.php': {
                        post: {
                            tags: [T.restMe],
                            summary: 'Change my password',
                            description: 'The new password needs at least 8 characters and must differ from the current one.',
                            requestBody: jsonBody('PasswordChange', {
                                current_password: 'brandon123',
                                new_password: 'a-new-password',
                                confirm_password: 'a-new-password'
                            }),
                            responses: {
                                '200': {
                                    description: 'Password updated',
                                    content: json({
                                        type: 'object',
                                        properties: {
                                            success: { type: 'boolean', example: true },
                                            message: { type: 'string', example: 'Your password has been updated' }
                                        }
                                    })
                                },
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '415': response('UnsupportedMediaType'),
                                '422': response('ValidationError'),
                                '500': response('ServerError')
                            }
                        }
                    },

                    // ------------------------------------------------------------
                    // Employee: My leave
                    // ------------------------------------------------------------
                    '/api/me/leave_requests.php': {
                        get: {
                            tags: [T.restMyLv],
                            summary: 'List my leave requests',
                            description: 'Newest first.',
                            parameters: [leaveStatusParam],
                            responses: {
                                '200': list('Leave requests retrieved', 'LeaveRequest'),
                                '400': response('BadRequest'),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '500': response('ServerError')
                            }
                        },
                        post: {
                            tags: [T.restMyLv],
                            summary: 'File a leave request',
                            description: 'Send `leave_type_id` (see `GET /api/leave_types.php`) or a custom `other_leave_type` name. ' +
                                'The start date cannot be in the past, and you can file 1 request every 24 hours (429 otherwise). ' +
                                'The request starts as Pending and HR is notified in realtime (`leave.filed`).',
                            requestBody: jsonBody('LeaveFile', {
                                leave_type_id: 1,
                                start_date: '2026-12-01',
                                end_date: '2026-12-03',
                                reason: 'Family vacation'
                            }),
                            responses: {
                                '201': ok('Leave request filed', schema('LeaveRequest'), {
                                    realtime_event: realtimeEvent('leave.filed'),
                                    next_request_available_at: { type: 'string', example: '2026-11-07 09:30:00', description: 'Philippine time' }
                                }),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '415': response('UnsupportedMediaType'),
                                '422': response('ValidationError'),
                                '429': {
                                    description: 'Already filed a request in the last 24 hours',
                                    headers: {
                                        'Retry-After': { description: 'Seconds until the next request is allowed', schema: { type: 'integer' } }
                                    },
                                    content: json({
                                        allOf: [schema('Error'), {
                                            type: 'object',
                                            properties: {
                                                retry_after_seconds: { type: 'integer', example: 3600 },
                                                next_request_available_at: { type: 'string', example: '2026-11-07 09:30:00' }
                                            }
                                        }]
                                    })
                                },
                                '500': response('ServerError')
                            }
                        }
                    },
                    '/api/me/leave_request_cancel.php': {
                        post: {
                            tags: [T.restMyLv],
                            summary: 'Cancel my Pending leave request',
                            description: 'Only your own Pending requests can be cancelled. HR is notified in realtime (`leave.cancelled`).',
                            requestBody: jsonBody('LeaveCancel', { id: 1 }),
                            responses: {
                                '200': ok('Request cancelled', schema('LeaveRequest'), {
                                    realtime_event: realtimeEvent('leave.cancelled')
                                }),
                                '401': response('Unauthorized'),
                                '403': response('Forbidden'),
                                '404': response('NotFound'),
                                '409': response('Conflict'),
                                '415': response('UnsupportedMediaType'),
                                '422': response('ValidationError'),
                                '500': response('ServerError')
                            }
                        }
                    },

                    // ------------------------------------------------------------
                    // Realtime & shared
                    // ------------------------------------------------------------
                    '/api/realtime_token.php': {
                        get: {
                            tags: [T.restShared],
                            summary: 'Get a realtime WebSocket token',
                            description: 'Short-lived (5 minute) token for `ws://<host>:8090/ws?token=...`. ' +
                                'The channels come from the permission matrix: `hr` and `admin` get `hr` (every request), a `manager` gets one `employee:<id>` channel per person on their team, ' +
                                'and an `employee` gets only their own `employee:<id>`. A deactivated account or a role that has no leave access gets 401 or 403.',
                            responses: {
                                '200': {
                                    description: 'Token issued',
                                    content: json(schema('RealtimeToken'))
                                },
                                '401': { description: 'Not signed in', content: json(schema('RealtimeError')) },
                                '403': { description: 'This account has no realtime channel', content: json(schema('RealtimeError')) },
                                '503': { description: 'Realtime server is not configured', content: json(schema('RealtimeError')) }
                            }
                        }
                    },
                    '/api/leave_types.php': {
                        get: {
                            tags: [T.restShared],
                            summary: 'List active leave types',
                            description: 'The same choices as the "File leave" form.',
                            responses: {
                                '200': list('Leave types retrieved', 'LeaveType'),
                                '401': response('Unauthorized'),
                                '500': response('ServerError')
                            }
                        }
                    }
                };

        // =====================================================================
        // Auth & account setup, Public, Legacy
        // =====================================================================
        const authPaths = {
            '/': {
                get: op(T.auth, 'Site entry point (redirect)', 'everyone', 'none', 'na',
                    '`index.php` always redirects to the login page.',
                    { responses: { '302': to('Redirect to the login page', '/authentication/login.php') } })
            },
            '/authentication/login.php': {
                get: op(T.auth, 'Sign-in page', 'everyone', 'none', 'na',
                    'A visitor who is already signed in is redirected to their home page instead.',
                    { responses: { '200': page('Sign-in form'), '302': to('Already signed in: sent to the home page of the role.', '/employee/dashboard.php') } }),
                post: op(T.auth, 'Sign in (creates the session)', 'everyone', 'none', 'none',
                    'Accepts the username **or** the email of the linked employee (case-insensitive). The account must have finished password setup. ' +
                    'Every failure is recorded in the audit log as `login.failed` and every success as `login`. ' +
                    'This handler does not limit attempts: it only logs them (the `LoginFailuresElevated` alert in monitoring watches the log).\n\n' +
                    'The session id is regenerated on success and the `PHPSESSID` cookie is set.',
                    {
                        requestBody: form({
                            identifier: str('Username or employee email', { example: 'admin' }),
                            password: str('Account password', { format: 'password' })
                        }, ['identifier', 'password'], { identifier: 'admin', password: 'your-password' }),
                        responses: {
                            '302': to('Signed in. Redirect by role: `admin` → /admin/dashboard.php; `hr` and `payroll` → /hr/dashboard.php; `manager` → /manager/dashboard.php; `employee` → /employee/dashboard.php.', '/employee/dashboard.php'),
                            '200': page('Sign-in failed: the form is shown again with an error such as `Invalid credentials.` or an inactive/suspended-account message. **The status is 200, not 401.**')
                        }
                    })
            },
            '/authentication/logout.php': {
                get: op(T.auth, 'Sign out', 'any signed-in user', 'none', 'none',
                    'Records `logout` in the audit log, destroys the session and expires the cookie. It is a plain **GET**, so any page can trigger it (low impact).',
                    { responses: { '302': to('Session destroyed; sent to the login page.', '/authentication/login.php') } })
            },
            '/authentication/forgot_password.php': {
                get: op(T.auth, 'Forgot-password page', 'everyone', 'none', 'na', null, { responses: { '200': page('Request form (also creates the `csrf_token` session value)') } }),
                post: op(T.auth, 'Request a password-reset email', 'everyone', 'none', 'token2',
                    'Sends a one-time reset link (`/authentication/reset_password.php?token=<64 hex>`) when the email belongs to an active account. ' +
                    'The page shows the same generic message whether or not the email exists.',
                    {
                        requestBody: form({ csrf_token: csrf2Field, email: str('Email of the account', { format: 'email' }) }, ['csrf_token', 'email'],
                            { csrf_token: '<session csrf_token>', email: 'maria.reyes@example.com' }),
                        responses: { '200': page('Generic confirmation (or a CSRF / validation error message)') }
                    })
            },
            '/authentication/reset_password.php': {
                get: op(T.auth, 'Reset-password page', 'anyone holding a valid reset token', 'none', 'na', null, {
                    parameters: [qp('token', 'One-time reset token (64 lowercase hex characters) from the email', { type: 'string', pattern: '^[a-f0-9]{64}$' }, { required: true })],
                    responses: { '200': page('Form when the token is valid; an "invalid or expired" message otherwise') }
                }),
                post: op(T.auth, 'Set a new password with a reset token', 'anyone holding a valid reset token', 'none', 'token2', null, {
                    requestBody: form({
                        token: str('Reset token (64 hex)', { pattern: '^[a-f0-9]{64}$' }),
                        csrf_token: csrf2Field,
                        password: str('New password', { format: 'password' }),
                        confirm_password: str('Repeat the new password', { format: 'password' })
                    }, ['token', 'csrf_token', 'password', 'confirm_password']),
                    responses: { '200': page('Success message, or the form again with validation errors') }
                })
            },
            '/authentication/setup_password.php': {
                get: op(T.auth, 'First-time password setup page (invitation link)', 'a user holding an invitation token', 'none', 'na',
                    'Reached from the invitation email created by `/admin/create_user.php` or `/admin/resend_invitation.php`.', {
                    parameters: [qp('token', 'One-time invitation token (64 hex characters)', { type: 'string', pattern: '^[a-f0-9]{64}$' }, { required: true })],
                    responses: { '200': page('Form when the invitation is valid; an expired/invalid message otherwise') }
                }),
                post: op(T.auth, 'Complete account setup (choose a password)', 'a user holding an invitation token', 'none', 'token2',
                    'Marks the account as set up (`setup_completed = 1`), after which the user can sign in.', {
                    requestBody: form({
                        token: str('Invitation token (64 hex)', { pattern: '^[a-f0-9]{64}$' }),
                        csrf_token: csrf2Field,
                        password: str('New password', { format: 'password' }),
                        confirm_password: str('Repeat the new password', { format: 'password' })
                    }, ['token', 'csrf_token', 'password', 'confirm_password']),
                    responses: { '200': page('Success message, or the form again with validation errors') }
                })
            },

            // ---------------------------------------------------------------- Public
            '/careers.php': {
                get: op(T.pub, 'Public careers page / live vacancy feed', 'everyone (no sign-in)', 'none', 'na',
                    'Without parameters it returns the HTML application page. With `ajax=vacancies` it returns the open vacancies as JSON (the page polls this for its "live" list).', {
                    parameters: [qp('ajax', 'Return the open vacancies as JSON instead of the page', { type: 'string', enum: ['vacancies'] })],
                    responses: {
                        '200': {
                            description: 'HTML page, or JSON when `ajax=vacancies`',
                            content: Object.assign({}, htmlContent, json({
                                type: 'object',
                                properties: {
                                    ok: { type: 'boolean', example: true },
                                    server_time: { type: 'string', example: '09:30:15 AM' },
                                    vacancies: { type: 'array', items: { type: 'object', additionalProperties: true, example: { id: 1, title: 'Software Developer', department: 'Information Technology', employment_type: 'Full-time', openings: 2 } } }
                                }
                            }))
                        },
                        '500': okJson('Database error (`ajax=vacancies` only)', { ok: { type: 'boolean', example: false }, error: { type: 'string' } })
                    }
                }),
                post: op(T.pub, 'Submit a job application', 'everyone (no sign-in)', 'none', 'none',
                    'Creates a `job_applicants` row at stage `Applied` and publishes the realtime event `recruitment.applicant_submitted` to HR. ' +
                    'There is no CAPTCHA or rate limit, and the handler does not check that the vacancy is still `Open`.', {
                    requestBody: form({
                        full_name: str('Applicant name'),
                        email: str('Applicant email', { format: 'email' }),
                        phone: str('Phone number (optional)'),
                        vacancy_id: idStr('`job_vacancies.id` to apply for'),
                        cover_notes: str('Cover notes (optional)')
                    }, ['full_name', 'email', 'vacancy_id'], { full_name: 'Juan Dela Cruz', email: 'juan@example.com', phone: '09171234567', vacancy_id: 1, cover_notes: 'Available immediately' }),
                    responses: { '200': page('The page again, showing a success message or an error message. **Errors are also status 200.**') }
                })
            },
            '/uploads/avatars/{file}': {
                get: op(T.pub, 'Profile photo (static file)', 'everyone (served directly by Apache)', 'none', 'na',
                    'Photos uploaded through `POST /api/me/avatar.php` or `POST /employee/upload_avatar.php`. File names look like `emp_<id>_<random>.png`; the random part is the only protection, because Apache serves the folder without a login.', {
                    parameters: [pathp('file', 'File name', { type: 'string' }, 'emp_1_3f9a1c2b7d4e.png')],
                    responses: { '200': { description: 'Image', content: { 'image/*': { schema: { type: 'string', format: 'binary' } } } }, '404': { description: 'No such file' } }
                })
            },
            '/swagger.php': {
                get: op(T.pub, 'This API documentation', 'everyone (no sign-in)', 'none', 'na',
                    'The documentation page itself is public. **Try it out** calls use whatever session you hold in the same browser.', { responses: { '200': page('Swagger UI') } })
            },

            // ---------------------------------------------------------------- Legacy / broken
            '/test_email.php': {
                get: op(T.legacy, 'Send a test email (developer leftover)', 'everyone (no sign-in)', 'none', 'na',
                    '**Remove before production.** Every request sends a test email through your SMTP account to a hard-coded address, so anyone can use it to burn your mail quota or spam that inbox.', {
                    deprecated: true,
                    responses: { '200': { description: 'Plain text: `SUCCESS: ...` or `ERROR: ...`', content: { 'text/plain': { schema: { type: 'string' } } } } }
                })
            },
            '/authentication/roleManagement.php': {
                post: op(T.legacy, 'Old sign-in handler (not used by any page)', 'everyone', 'none', 'none',
                    'A leftover second login handler. Nothing links to it. Unlike `login.php` it skips the setup, status and employment checks, does not log to the audit trail and does not store a role in the session (guarded pages therefore reject the resulting session). **Delete the file.**', {
                    deprecated: true,
                    requestBody: form({ username: str('Username'), password: str('Password', { format: 'password' }) }, ['username', 'password']),
                    responses: { '302': to('Credentials accepted: sent to `employee/dashboard.php` (relative URL).', 'employee/dashboard.php'), '200': { description: 'Plain text `Invalid username or password.` or `Please fill it all up`', content: { 'text/plain': { schema: { type: 'string' } } } } }
                })
            },
            '/authentication/generate-setup-link.php': {
                post: op(T.legacy, 'Generate a password-setup link (broken, unused)', '`admin`', 'user', 'token2',
                    '**Currently fails.** The file requires `/config/database.php` relative to the wrong folder (the request ends in a fatal error), and even if it loaded, the link it builds points to `https://localhost:8000/setup-password.php`, a page that does not exist (the real one is `/authentication/setup_password.php`). Use `POST /admin/create_user.php` or `POST /admin/resend_invitation.php` instead. Admin is checked from the session role only.', {
                    deprecated: true,
                    requestBody: form({ csrf_token: csrf2Field, user_id: idStr('`users.id` of an Active account that has not finished setup') }, ['csrf_token', 'user_id']),
                    responses: { '200': page('A page that shows the link (when the file loads)'), '403': { description: 'Plain text `Access denied.` or `Invalid request...`' }, '500': { description: 'Fatal error: missing include' } }
                })
            },
            '/admin/update_user_role.php': {
                get: op(T.legacy, 'Dead file: an old copy of the Rbac class', 'everyone', 'none', 'na',
                    'Not an endpoint. The file contains an outdated copy of `classes/Rbac.php` (284 lines versus 617 in the real class) and produces an empty page when requested. Role changes are made in `POST /admin/users.php` (`action=save_account`). **Delete the file**, because including it next to the real class would define `Rbac` twice.', {
                    deprecated: true, responses: { '200': { description: 'Empty response' } }
                })
            },
            '/hr/api/hr_cron_notifications.php': {
                get: op(T.legacy, 'Notification bell feed (broken: wrong folder)', 'signed-in `employee`, `hr`, `admin`', 'role', 'na',
                    '**Currently unreachable.** The page code calls `GET /api/hr_cron_notifications.php`, but the file lives in `hr/api/`, so that URL returns 404. At its real location it fails anyway: it includes `../authentication/guard.php` and `../config/database.php`, which resolve to `hr/authentication/` and `hr/config/`, and neither exists. ' +
                    'Intended behaviour: returns up to 12 notifications (leave requests pending 2+ days and payout-due alerts) kept in a JSON file in the system temp folder. **Fix:** move the file to `api/` and change the includes to `../authentication/guard.php` and `../config/database.php` as seen from `api/`.', {
                    deprecated: true,
                    parameters: [
                        qp('action', '`list` (default) or `run_cron` (forces the automatic checks to run now)', { type: 'string', enum: ['list', 'run_cron'], default: 'list' }),
                        qp('audience', '`hr` (default for hr/admin) or `employee`. Non-HR users are always treated as `employee`.', { type: 'string', enum: ['hr', 'employee'] })
                    ],
                    responses: {
                        '200': okJson('Notifications', {
                            ok: { type: 'boolean', example: true }, audience: { type: 'string', example: 'hr' }, last_run_at: { type: 'string' }, last_summary: { type: 'string' },
                            unread_count: { type: 'integer', example: 2 },
                            notifications: { type: 'array', items: { type: 'object', additionalProperties: true, example: { id: 'hr_none', category: 'info', title: 'Auto-Monitor Active', message: '...', time: 'Auto', url: null } } }
                        }),
                        '401': okJson('Role not allowed', { ok: { type: 'boolean', example: false }, error: { type: 'string', example: 'Unauthorized' }, notifications: { type: 'array', items: {} }, unread_count: { type: 'integer' } })
                    }
                })
            },
            '/employee/api/hr_dashboard_stats.php': {
                get: op(T.legacy, 'HR dashboard live statistics (broken: wrong folder)', '`hr`, `admin`', 'guard', 'na',
                    '**Currently unreachable.** The HR dashboard tries `/api/hr_dashboard_stats.php`, `../api/hr_dashboard_stats.php` and `/hr/api/hr_dashboard_stats.php`; the file is in `employee/api/`, none of those URLs exist, and at its real location its includes (`../authentication/guard.php`, `../config/database.php`) resolve to `employee/authentication/` and `employee/config/`, which do not exist either. ' +
                    'Intended behaviour: daily attendance numbers for one date as JSON, or as a CSV download with `export=csv`. **Fix:** move it to `api/` and correct the include paths.', {
                    deprecated: true,
                    parameters: [
                        qp('date', 'Day to report (default: today, Asia/Manila)', { type: 'string', format: 'date' }),
                        qp('export', 'Download the day as CSV', { type: 'string', enum: ['csv'] })
                    ],
                    responses: {
                        '200': { description: 'JSON statistics, or CSV when `export=csv`', content: Object.assign({ 'application/json': { schema: { type: 'object', additionalProperties: true } } }, { 'text/csv': { schema: { type: 'string' } } }) },
                        '503': okJson('Database unavailable', { ok: { type: 'boolean', example: false } })
                    }
                })
            }
        };

        // =====================================================================
        // Admin
        // =====================================================================
        const BK = '`admin` only (Backup Management is limited to the Super Admin)';
        const adminPaths = {
            '/admin/dashboard.php': {
                get: op(T.admUsers, 'Admin dashboard', '`admin` (needs `user_management` view, scope all)', 'guard', 'na',
                    'Account, leave, hiring and audit charts plus a month calendar. The query string only changes what is displayed.', {
                    parameters: [
                        qp('m', 'Calendar month, `YYYY-MM` (default: current month)', { type: 'string', pattern: '^\\d{4}-\\d{2}$' }),
                        qp('trend', 'Growth chart grouping', { type: 'string', enum: ['monthly', 'yearly'], default: 'monthly' }),
                        qp('year', 'Year for the growth chart', { type: 'integer' })
                    ],
                    responses: guarded({ '200': page('Dashboard') })
                })
            },
            '/admin/users.php': {
                get: op(T.admUsers, 'User accounts list', '`admin` (needs `user_management` view)', 'guard', 'na', 'Server-side paginated list.', {
                    parameters: [
                        qp('search', 'Username, name or email'),
                        qp('department', 'Department name filter'),
                        qp('account_status', 'Account filter: `pending` = has not finished password setup; `active` / `inactive` apply to accounts that have', { type: 'string', default: 'all', enum: ['all', 'pending', 'active', 'inactive'] }),
                        qp('sort', 'Sort order', { type: 'string', default: 'newest', enum: ['newest', 'oldest', 'name_asc', 'name_desc', 'username_asc', 'department_asc', 'department_desc'] }),
                        qp('page', 'Page number', { type: 'integer', minimum: 1, default: 1 })
                    ],
                    responses: guarded({ '200': page('User list') })
                }),
                post: op(T.admUsers, 'Edit an account or change its status', '`admin` (needs `user_management` edit)', 'guard', 'token',
                    'Two actions chosen by the `action` field. Pick one in the **Examples** drop-down. Role and rank changes take effect on the next request of that user (the guard compares the session role with the database).\n\nOn success the page redirects back to the list with a flash message stored in the session.', {
                    requestBody: multiForm('action', {
                        save_account: {
                            summary: 'Change username, role, rank and status', required: ['user_id', 'username', 'role', 'status'],
                            props: {
                                user_id: idStr('`users.id`'), username: str('New username (min 3 characters)'),
                                role: str('Account role', { enum: ['admin', 'hr', 'employee'] }),
                                rank: str('Employee rank (only used for accounts linked to an employee)', { enum: ['employee', 'team_leader', 'manager'] }),
                                status: str('Account status', { enum: ['Active', 'Inactive'] })
                            },
                            example: { user_id: 5, username: 'maria.reyes', role: 'employee', rank: 'team_leader', status: 'Active' }
                        },
                        change_status: {
                            summary: 'Activate or deactivate an account', required: ['user_id', 'status'],
                            props: { user_id: idStr('`users.id`'), status: str('New status', { enum: ['Active', 'Inactive'] }) },
                            example: { user_id: 5, status: 'Inactive' }
                        }
                    }, true),
                    responses: guarded({ '302': after('Saved (or refused, with a flash message). Redirects to the list, keeping the filters.', '/admin/users.php') })
                })
            },
            '/admin/create_user.php': {
                get: op(T.admUsers, 'Create-account page', '`admin`', 'guard', 'na', 'Also removes expired pending (never-activated) accounts every time it is opened.', { responses: guarded({ '200': page('Form') }) }),
                post: op(T.admUsers, 'Create a login account and send the invitation email', '`admin` (needs `user_management` edit)', 'guard', 'token',
                    'Creates the account with status `Pending` setup, creates a one-time setup token and emails the link `/authentication/setup_password.php?token=...`. `employee` and `hr` accounts must be linked to an employee without a login; only an administrator can create an `admin`. ' +
                    'Manager and team leader are **ranks** of an employee, not roles.\n\n' +
                    'Send the header `X-Requested-With: XMLHttpRequest` to get JSON; without it the browser is redirected back to the page and the message is kept in the session.', {
                    parameters: [ajaxHeader],
                    requestBody: csrfForm({
                        role: str('Account role', { enum: ['admin', 'hr', 'employee'] }),
                        username: str('Username (min 3 characters)'),
                        status: str('Initial status', { enum: ['Active', 'Inactive'], default: 'Active' }),
                        employee_id: idStr('`employees.id` to link (required for `employee` and `hr`)'),
                        email: str('Invitation address (defaults to the linked employee email)', { format: 'email' })
                    }, ['role', 'username'], { role: 'employee', username: 'maria.reyes', status: 'Active', employee_id: 5 }),
                    responses: guarded({
                        '200': okJson('JSON result (AJAX mode). `warning: true` means the account was created but the email could not be sent.', {
                            success: { type: 'boolean', example: true }, message: { type: 'string', example: 'Account created and invitation sent.' },
                            errors: { type: 'array', items: { type: 'string' } }, warning: { type: 'boolean', example: false }
                        }),
                        '302': after('Not AJAX: redirected back to the form (result is in the session flash).', '/admin/create_user.php')
                    })
                })
            },
            '/admin/change_user_status.php': {
                post: op(T.admUsers, 'Activate or deactivate an account (form action)', '`admin`', 'guard', 'token',
                    'Extra checks apply when deactivating an administrator. Deactivated accounts are refused by every guard on their next request. Other methods are redirected to the list.', {
                    requestBody: csrfForm({ user_id: idStr('`users.id`'), action: str('What to do', { enum: ['activate', 'deactivate'] }) }, ['user_id', 'action'], { user_id: 5, action: 'deactivate' }),
                    responses: guarded({ '302': after('Done (or refused). Redirects to the list with a flash message.', '/admin/users.php') })
                })
            },
            '/admin/delete_pending_account.php': {
                post: op(T.admUsers, 'Delete an account that has not finished setup', '`admin`', 'guard', 'token',
                    'Deletes the pending account and its invitation tokens. Accounts that already completed setup are not deleted by this endpoint.', {
                    requestBody: csrfForm({ user_id: idStr('`users.id` of a pending account') }, ['user_id'], { user_id: 12 }),
                    responses: guarded({ '302': after('Done. Redirects to the list with a flash message.', '/admin/users.php') })
                })
            },
            '/admin/resend_invitation.php': {
                post: op(T.admUsers, 'Send a fresh invitation email', '`admin`', 'guard', 'token',
                    'Creates a new setup token (older unused ones are invalidated) and emails it.', {
                    requestBody: csrfForm({ user_id: idStr('`users.id` of a pending account') }, ['user_id'], { user_id: 12 }),
                    responses: guarded({ '302': after('Done. Redirects to the list with a flash message.', '/admin/users.php') })
                })
            },
            '/admin/permissions.php': {
                get: op(T.admUsers, 'System Settings: permission matrix', '`admin` (needs `system_settings`)', 'guard', 'na',
                    'Shows the role and rank permission matrix stored in `role_permissions` / `rank_permissions`. Every API and page check reads it, so edits apply on the next request.', { responses: guarded({ '200': page('Matrix editor') }) }),
                post: op(T.admUsers, 'Save the permissions of one role or rank', '`admin`', 'guard', 'token',
                    'Replaces the enabled modules and actions of one role or rank. Built-in protected roles cannot be edited.', {
                    requestBody: {
                        required: true,
                        content: {
                            [FORM]: {
                                schema: {
                                    type: 'object', required: ['csrf', 'config_type', 'config_key'],
                                    properties: {
                                        csrf: csrfField,
                                        config_type: str('What is being edited', { enum: ['role', 'rank'] }),
                                        config_key: str('Role key (`hr`, `employee`) or rank key (`team_leader`, `manager`)'),
                                        'module_enabled[]': { type: 'array', items: { type: 'string' }, description: 'Module keys to enable, for example `employee_records`, `attendance`, `leave_requests`, `payroll`, `payslips`, `audit_logs`' },
                                        'actions[<module>][]': { type: 'array', items: { type: 'string', enum: ['view', 'create', 'edit', 'delete', 'approve', 'submit'] }, description: 'Abilities granted per module (one array per module key)' }
                                    }
                                }
                            }
                        }
                    },
                    responses: guarded({ '302': after('Saved. Redirects back to the matrix.', '/admin/permissions.php') })
                })
            },

            // ------------------------------------------------------------- Audit trail
            '/admin/audit_logs.php': {
                get: op(T.admAudit, 'Audit trail (page or CSV export)', '`admin` (needs `audit_logs` view)', 'guard', 'na',
                    'Every sign-in, failed sign-in, approval, payroll change and account change is recorded here. With `export=csv` the **filtered** result is downloaded (values starting with `=`, `+`, `-` or `@` are neutralised against CSV formula injection).', {
                    parameters: [
                        qp('action', 'Action key, for example `login`, `login.failed`, `user.update`'),
                        qp('entity_type', 'Entity type, for example `user`, `employee`, `leave_request`'),
                        qp('actor', 'Who did it (username or name)'),
                        qp('severity', 'Severity bucket (derived from the action and its details)', { type: 'string', enum: ['info', 'medium', 'high'] }),
                        qp('q', 'Free-text search in the details'),
                        qp('date_from', 'From date (YYYY-MM-DD)', { type: 'string', format: 'date' }),
                        qp('date_to', 'To date (YYYY-MM-DD)', { type: 'string', format: 'date' }),
                        qp('page', 'Page number', { type: 'integer', minimum: 1, default: 1 }),
                        qp('export', 'Download all rows that match the filters as a CSV file', { type: 'string', enum: ['csv'] })
                    ],
                    responses: guarded({ '200': { description: 'HTML page, or a CSV file when `export=csv`', content: Object.assign({}, htmlContent, { 'text/csv': { schema: { type: 'string' } } }) } })
                })
            },

            // ------------------------------------------------------------- Backups
            '/admin/backup_management.php': {
                get: op(T.admBackup, 'Backup Management page', BK, 'guard', 'na',
                    'Lists backups, activity, restore history and the automatic-backup settings. The actions below are posted from this page.', { responses: guarded({ '200': page('Backup Management') }) })
            },
            '/admin/backup/create.php': {
                post: op(T.admBackup, 'Run a backup now', BK, 'guard', 'token',
                    'Drops a request file into the shared `/requests` folder for the backup worker and **waits up to 60 seconds** for the result. A result shows as a flash message; if the worker is still busy the message says the backup is still processing.', {
                    requestBody: csrfForm({}, [], {}),
                    responses: guarded({ '302': after('Finished, still processing, or failed: always a redirect to the page with a flash message.', '/admin/backup_management.php'), '405': { description: 'Plain text `Method not allowed.` (anything but POST)' } })
                })
            },
            '/admin/backup/download.php': {
                get: op(T.admBackup, 'Download a backup file', BK, 'guard', 'na',
                    'Streams the `.sql.gz` archive. The name is validated and resolved inside `/backups` to block path traversal. **The download contains the whole database** (password hashes, personal data, payroll): treat it as top-secret.', {
                    parameters: [qp('file', 'Backup file name', { type: 'string', pattern: '^(hris_backup|hris_pre_restore)_\\d{4}-\\d{2}-\\d{2}_\\d{6}\\.sql\\.gz$' }, { required: true, example: 'hris_backup_2026-11-27_020000.sql.gz' })],
                    responses: guarded({
                        '200': { description: 'The gzip archive', headers: { 'Content-Disposition': { schema: { type: 'string' } } }, content: { 'application/gzip': { schema: { type: 'string', format: 'binary' } } } },
                        '400': { description: 'Plain text `Invalid backup filename.`' }, '404': { description: 'Plain text `Backup file not found.`' }, '405': { description: 'Not a GET' }
                    })
                })
            },
            '/admin/backup/verify.php': {
                post: op(T.admBackup, 'Verify a backup archive', BK, 'guard', 'token',
                    'Opens the archive and checks that it is readable and complete, without restoring it.', {
                    requestBody: csrfForm({ filename: str('Backup file name', { pattern: '^hris_backup_\\d{4}-\\d{2}-\\d{2}_\\d{6}\\.sql\\.gz$' }) }, ['filename'], { filename: 'hris_backup_2026-11-27_020000.sql.gz' }),
                    responses: guarded({
                        '200': okJson('Archive is valid', { success: { type: 'boolean', example: true }, message: { type: 'string' } }),
                        '404': okJson('File not found', { success: { type: 'boolean', example: false }, message: { type: 'string', example: 'Backup file not found.' } }),
                        '422': okJson('Invalid name, unreadable archive or failed verification', { success: { type: 'boolean', example: false }, message: { type: 'string', example: 'Backup archive verification failed.' } })
                    })
                })
            },
            '/admin/backup/restore_test.php': {
                post: op(T.admBackup, 'Test-restore a backup into a scratch database', BK, 'guard', 'token',
                    'Restores into a throw-away database to prove the backup works. Can run up to 240 seconds. The live database is not touched.', {
                    requestBody: csrfForm({ filename: str('Backup file name', { pattern: '^hris_backup_\\d{4}-\\d{2}-\\d{2}_\\d{6}\\.sql\\.gz$' }) }, ['filename'], { filename: 'hris_backup_2026-11-27_020000.sql.gz' }),
                    responses: guarded({ '302': after('Result shown as a flash message on the backup page.', '/admin/backup_management') })
                })
            },
            '/admin/backup/restore.php': {
                post: op(T.admBackup, 'Restore the live database from a backup', BK, 'user', 'token',
                    '**Destructive.** Queues a restore of the live database (a `hris_pre_restore_*` safety copy is made by the worker first). Returns immediately with a `request_id`; poll `GET /admin/backup/restore_status.php`. The restore is tied to the user who started it. ' +
                    'Access is checked by `BackupAuth` (database-verified admin) before this file runs.', {
                    requestBody: csrfForm({ filename: str('Backup to restore', { pattern: '^(hris_backup|hris_pre_restore)_\\d{4}-\\d{2}-\\d{2}_\\d{6}\\.sql\\.gz$' }) }, ['filename'], { filename: 'hris_backup_2026-11-27_020000.sql.gz' }),
                    responses: guarded({
                        '202': okJson('Restore queued', { success: { type: 'boolean', example: true }, request_id: { type: 'string', format: 'uuid' }, message: { type: 'string' } }),
                        '404': okJson('Backup not found', { success: { type: 'boolean', example: false }, message: { type: 'string' } }),
                        '405': okJson('Not a POST', { success: { type: 'boolean', example: false }, message: { type: 'string' } }),
                        '422': okJson('Invalid file name', { success: { type: 'boolean', example: false }, message: { type: 'string' } }),
                        '500': okJson('Could not prepare the request', { success: { type: 'boolean', example: false }, message: { type: 'string' } }),
                        '503': okJson('Restore service unavailable', { success: { type: 'boolean', example: false }, message: { type: 'string' } })
                    })
                })
            },
            '/admin/backup/restore_status.php': {
                get: op(T.admBackup, 'Poll the progress of a restore', BK, 'guard', 'na',
                    'Only the administrator who started the restore can read its status.', {
                    parameters: [qp('request_id', 'The `request_id` returned by the restore call', { type: 'string', format: 'uuid' }, { required: true })],
                    responses: {
                        '200': okJson('Current state', {
                            success: { type: 'boolean', example: true }, request_id: { type: 'string' },
                            status: { type: 'string', example: 'pending' }, stage: { type: 'string', example: 'queued' }, message: { type: 'string', example: 'Your restore request is waiting to be processed.' }
                        }),
                        '401': okJson('Session expired', { success: { type: 'boolean', example: false }, message: { type: 'string' } }),
                        '403': okJson('Not an admin, or not your restore request', { success: { type: 'boolean', example: false }, message: { type: 'string' } }),
                        '404': okJson('Unknown request id', { success: { type: 'boolean', example: false }, message: { type: 'string' } }),
                        '422': okJson('Invalid request id', { success: { type: 'boolean', example: false }, message: { type: 'string' } }),
                        '503': okJson('Status service unavailable', { success: { type: 'boolean', example: false }, message: { type: 'string' } })
                    }
                })
            },
            '/admin/backup/save_settings.php': {
                post: op(T.admBackup, 'Save the automatic-backup schedule', BK, 'guard', 'token',
                    'The scheduler reads these settings from `hris_backup_metadata.backup_settings`. Invalid values return a plain-text 422.', {
                    requestBody: csrfForm({
                        enabled: str('`1` to switch automatic backups on', { enum: ['0', '1'] }),
                        frequency: str('How often', { enum: ['hourly', 'daily', 'weekly', 'monthly'], default: 'daily' }),
                        backup_minute: int('Minute of the hour for hourly backups (0-59)', { minimum: 0, maximum: 59 }),
                        backup_time: str('Time of day `HH:MM` for daily/weekly/monthly', { default: '02:00' }),
                        backup_day: int('Day (weekday number for weekly, day of month for monthly)'),
                        retention_days: int('Days to keep backups', { default: 30 })
                    }, [], { enabled: '1', frequency: 'daily', backup_time: '02:00', retention_days: 30 }),
                    responses: guarded({ '302': after('Saved. Redirects to the backup page.', '/admin/backup_management.php'), '422': { description: 'Plain text, for example `Invalid backup frequency.`' } })
                })
            },
            '/admin/backup/delete.php': {
                post: op(T.legacy, 'Delete a backup (empty file: not implemented)', BK, 'guard', 'na',
                    'The file exists but is **0 bytes**, so the request does nothing and returns an empty 200. Deleting backups is not available in the application yet.', {
                    deprecated: true, responses: { '200': { description: 'Empty response' } }
                })
            },
            '/admin/backup/settings.php': {
                get: op(T.legacy, 'Backup settings (stub)', BK, 'guard', 'na',
                    'A 4-line stub (the guard plus the comment "Your action code goes below this line"). The real handler is `save_settings.php`.', {
                    deprecated: true, responses: guarded({ '200': { description: 'Empty response' } })
                })
            }
        };

        // =====================================================================
        // HR
        // =====================================================================
        const HR = '`hr`, `admin`';
        const HRPAGE = '`hr`, `admin` (and a legacy `manager` session role)';
        const jsonResp = (desc) => okJson(desc, { ok: { type: 'boolean', example: true } });
        const hrPaths = {
            '/hr/dashboard.php': {
                get: op(T.hrRep, 'HR dashboard', HR, 'guard', 'na',
                    'KPI cards, charts, overdue-leave alerts and a realtime feed. The page connects to the WebSocket server with a token from `GET /api/realtime_token.php`. Its live-number refresh calls `hr_dashboard_stats.php`, which is currently unreachable (see **Legacy & broken**).', {
                    responses: guarded({ '200': page('Dashboard') })
                })
            },
            '/hr/report.php': {
                get: op(T.hrRep, 'Headcount report (page, live JSON or CSV)', HR, 'guard', 'na',
                    'The report sections are `_report_data.php` / `_report_section.php`, included by this page (requesting those two files directly returns 404).', {
                    parameters: [
                        qp('sort_by', 'Sort column of the headcount table'),
                        qp('dir', 'Sort direction', { type: 'string', enum: ['asc', 'desc'], default: 'asc' }),
                        qp('live_report', '`1` returns the numbers as JSON (used for auto-refresh)', { type: 'string', enum: ['1'] }),
                        qp('export', 'Download the headcount table as CSV', { type: 'string', enum: ['headcount_csv'] })
                    ],
                    responses: guarded({
                        '200': {
                            description: 'HTML page, JSON when `live_report=1`, or CSV when `export=headcount_csv`',
                            content: Object.assign({}, htmlContent, { 'text/csv': { schema: { type: 'string' } } }, json({
                                type: 'object',
                                properties: { ok: { type: 'boolean' }, updated_at: { type: 'string', example: '9:30:15 AM' }, stats: { type: 'object', additionalProperties: true }, headcount: { type: 'array', items: { type: 'object', additionalProperties: true } }, charts: { type: 'object', additionalProperties: true } }
                            }))
                        }
                    })
                })
            },

            // ------------------------------------------------------------- Employees & organisation
            '/hr/employees.php': {
                get: op(T.hrEmp, 'Employee directory', HR + ' (needs `employee_records` view, scope all)', 'guard', 'na',
                    'Server-rendered list. The page also embeds the visible rows as JSON for its client-side CSV export.', {
                    parameters: [
                        qp('q', 'Search by employee code, name or email'),
                        qp('sort_by', 'Sort column'), qp('dir', 'Sort direction', { type: 'string', enum: ['asc', 'desc'], default: 'asc' }),
                        qp('status_view', 'Which employees to list', { type: 'string', enum: ['active', 'non_active', 'all'], default: 'active' })
                    ],
                    responses: guarded({ '200': page('Employee table') })
                })
            },
            '/hr/add_employee.php': {
                get: op(T.hrEmp, 'Add-employee form', HR + ' (needs `employee_records` edit)', 'guard', 'na',
                    'Can be pre-filled from a recruitment applicant (the "Hire" button on the pipeline passes these parameters).', {
                    parameters: [
                        qp('app_id', 'Applicant id (`job_applicants.id`) being hired', { type: 'integer' }),
                        qp('full_name', 'Pre-fill: full name'), qp('email', 'Pre-fill: email'), qp('phone', 'Pre-fill: phone'),
                        qp('department', 'Pre-fill: department name'), qp('job_title', 'Pre-fill: position title')
                    ],
                    responses: guarded({ '200': page('Form') })
                }),
                post: op(T.hrEmp, 'Create an employee (form)', HR + ' (needs `employee_records` edit)', 'guard', 'none',
                    'The employee code (`EMP-###`) is generated. This is the form twin of `POST /api/employees.php`, which is the better choice for scripts.', {
                    requestBody: form({
                        app_id: int('Applicant being hired (optional)'),
                        first_name: str('First name'), middle_name: str('Middle name'), last_name: str('Last name'), suffix: str('Suffix'),
                        date_of_birth: dt('Date of birth'), gender: str('Gender', { enum: ['Male', 'Female', 'Other'] }),
                        phone: str('Phone'), email: str('Email', { format: 'email' }), address: str('Address'),
                        department_id: idStr('`departments.id`'), position_id: idStr('`positions.id`'),
                        rank: str('Rank', { enum: ['employee', 'team_leader', 'manager'], default: 'employee' }),
                        manager_id: idStr('`employees.id` of the manager (must have manager rank)'),
                        date_hired: dt('Date hired'),
                        employment_type: str('Employment type', { enum: ['Full-time', 'Part-time', 'Contract', 'Intern'], default: 'Full-time' }),
                        employment_status: str('Employment status', { enum: ['Active', 'Inactive', 'On Leave', 'Suspended'], default: 'Active' })
                    }, ['first_name', 'last_name', 'date_hired'], { first_name: 'Maria', last_name: 'Reyes', date_of_birth: '1996-03-14', gender: 'Female', email: 'maria.reyes@example.com', department_id: 2, position_id: 2, rank: 'employee', date_hired: '2026-12-01', employment_type: 'Full-time', employment_status: 'Active' }),
                    responses: guarded({ '302': after('Created: redirected to the employee list.', 'employees.php'), '200': page('Validation error: the form is shown again with a message.') })
                })
            },
            '/hr/view_employee.php': {
                get: op(T.hrEmp, 'Employee profile (page or JSON)', HR + ' (needs `employee_records` view)', 'guard', 'na',
                    'With `ajax=1` it returns the record plus the dropdown options used by the edit modal.', {
                    parameters: [
                        qp('id', 'Employee database id (`employees.id`)', { type: 'integer', minimum: 1 }, { required: true }),
                        qp('ajax', '`1` returns JSON instead of the page', { type: 'string', enum: ['1'] })
                    ],
                    responses: guarded({
                        '200': { description: 'HTML profile, or JSON when `ajax=1`', content: Object.assign({}, htmlContent, json({ type: 'object', properties: { ok: { type: 'boolean', example: true }, employee: schema('Employee'), departments: { type: 'array', items: { type: 'object', additionalProperties: true } }, positions: { type: 'array', items: { type: 'object', additionalProperties: true } }, managers: { type: 'array', items: { type: 'object', additionalProperties: true } } } })) },
                        '400': okJson('`ajax=1` and the id is invalid', { ok: { type: 'boolean', example: false }, error: { type: 'string', example: 'Invalid employee ID.' } }),
                        '404': okJson('`ajax=1` and the employee does not exist', { ok: { type: 'boolean', example: false }, error: { type: 'string', example: 'Employee not found.' } }),
                        '500': okJson('`ajax=1` and the profile could not be loaded', { ok: { type: 'boolean', example: false }, error: { type: 'string' } })
                    })
                })
            },
            '/hr/edit_employee.php': {
                get: op(T.hrEmp, 'Edit-employee form', HR + ' (needs `employee_records` edit)', 'guard', 'na', null, {
                    parameters: [qp('id', 'Employee database id', { type: 'integer', minimum: 1 }, { required: true })],
                    responses: guarded({ '200': page('Form'), '302': to('Unknown id: sent to the employee list. (Also used for the login redirect.)', '/hr/employees.php') })
                }),
                post: op(T.hrEmp, 'Update an employee (form or AJAX)', HR + ' (needs `employee_records` edit)', 'guard', 'none',
                    'Unlike the REST `PATCH`, this form sends **every** field. With `ajax=1` (or `X-Requested-With: XMLHttpRequest`) it answers JSON; otherwise it redirects to the profile. The manager must be an employee with manager rank and cannot be the employee themselves.', {
                    requestBody: form({
                        id: idStr('`employees.id` (may also be sent in the query string)'), ajax: str('`1` for a JSON answer', { enum: ['1'] }),
                        employee_id: str('Employee code, unique (for example `EMP-010`)'),
                        first_name: str('First name'), middle_name: str('Middle name'), last_name: str('Last name'), suffix: str('Suffix'),
                        date_of_birth: dt('Date of birth'), gender: str('Gender', { enum: ['Male', 'Female', 'Other'] }),
                        phone: str('Phone'), email: str('Email', { format: 'email' }), address: str('Address'),
                        department_id: idStr('`departments.id`'), position_id: idStr('`positions.id`'),
                        rank: str('Rank', { enum: ['employee', 'team_leader', 'manager'] }), manager_id: idStr('`employees.id` of the manager'),
                        date_hired: dt('Date hired'), employment_type: str('Employment type', { enum: ['Full-time', 'Part-time', 'Contract', 'Intern'] }),
                        employment_status: str('Employment status', { enum: ['Active', 'Inactive', 'On Leave', 'Suspended'] })
                    }, ['id'], { id: 5, ajax: '1', employee_id: 'EMP-005', first_name: 'Maria', last_name: 'Reyes', date_hired: '2026-12-01', employment_type: 'Full-time', employment_status: 'Active' }),
                    responses: guarded({
                        '200': okJson('`ajax=1`: updated', { ok: { type: 'boolean', example: true }, message: { type: 'string', example: 'Employee updated successfully.' } }),
                        '302': after('Not AJAX: redirected to the profile.', '/hr/view_employee.php?id=5'),
                        '400': okJson('`ajax=1`: invalid (duplicate code, bad manager, missing id ...)', { ok: { type: 'boolean', example: false }, error: { type: 'string', example: 'Employee ID already exists. Please use a different one.' } }),
                        '404': okJson('`ajax=1`: employee not found', { ok: { type: 'boolean', example: false }, error: { type: 'string' } })
                    })
                })
            },
            '/hr/employee_deactivate.php': {
                post: op(T.hrEmp, 'Deactivate an employee (form)', HR + ' (needs `employee_records` edit)', 'guard', 'none',
                    'Sets the employee to Inactive. Unlike `POST /api/employee_status.php` this form path changes the employee record only; use the REST endpoint to disable the login in the same step.', {
                    requestBody: form({ id: idStr('`employees.id`') }, ['id'], { id: 5 }),
                    responses: guarded({ '302': after('Done: redirected to the profile (or to the list when the id is invalid, or when the request is not a POST).', '/hr/view_employee.php?id=5') })
                })
            },
            '/hr/department.php': {
                get: op(T.hrEmp, 'Departments', HR + ' (needs `employee_records` edit)', 'guard', 'na', null, { responses: guarded({ '200': page('Department list and form') }) }),
                post: op(T.hrEmp, 'Create a department', HR + ' (needs `employee_records` edit)', 'guard', 'none', null, {
                    requestBody: form({ code: str('Short code'), name: str('Department name'), description: str('Description'), status: str('Status', { enum: ['Active', 'Inactive'], default: 'Active' }) }, ['code', 'name'], { code: 'IT', name: 'Information Technology', description: 'Software and infrastructure', status: 'Active' }),
                    responses: guarded({ '302': after('Saved: the page reloads.', 'department.php') })
                })
            },
            '/hr/position.php': {
                get: op(T.hrEmp, 'Positions', HR + ' (needs `employee_records` edit)', 'guard', 'na', null, { responses: guarded({ '200': page('Position list and form') }) }),
                post: op(T.hrEmp, 'Create a position', HR + ' (needs `employee_records` edit)', 'guard', 'none', null, {
                    requestBody: form({ code: str('Short code'), title: str('Position title'), description: str('Description'), status: str('Status', { enum: ['Active', 'Inactive'], default: 'Active' }) }, ['code', 'title'], { code: 'SWD', title: 'Software Developer', description: '', status: 'Active' }),
                    responses: guarded({ '302': after('Saved: the page reloads.', 'position.php') })
                })
            },

            // ------------------------------------------------------------- Leave
            '/hr/leave_management.php': {
                get: op(T.hrLeave, 'Leave management (requests, types, balances)', HR + ' (needs `leave_requests` edit)', 'guard', 'na', null, {
                    parameters: [
                        qp('tab', 'Which tab', { type: 'string', enum: ['requests', 'types', 'balances'], default: 'requests' }),
                        qp('status', 'Requests tab: status filter', { type: 'string', enum: ['Pending', 'Approved', 'Rejected', 'Cancelled'], default: 'Pending' }),
                        qp('emp', 'Balances tab: employee (`employees.id`)', { type: 'integer' }),
                        qp('year', 'Balances tab: year', { type: 'integer' }),
                        qp('q', 'Balances tab: employee search'),
                        qp('err', 'Error text to display (set by the redirect after a failed action)')
                    ],
                    responses: guarded({ '200': page('Leave management') })
                }),
                post: op(T.hrLeave, 'Create a leave type, allocate a balance or review a request', HR + ' (needs `leave_requests` edit)', 'guard', 'none',
                    'Three forms chosen by the `form` field. Approving deducts the days from the balance and publishes `leave.approved` in realtime (the JSON twin is `POST /api/leave_request_action.php`).', {
                    requestBody: multiForm('form', {
                        type_create: { summary: 'Create a leave type', required: ['leave_name'], props: { leave_name: str('Name'), description: str('Description'), default_days: int('Default yearly days'), status: str('Status', { enum: ['Active', 'Inactive'], default: 'Active' }) }, example: { leave_name: 'Study Leave', description: 'Exam preparation', default_days: 5, status: 'Active' } },
                        balance_alloc: { summary: 'Allocate days to an employee for a year', required: ['employee_id', 'leave_type_id', 'year', 'allocated_days'], props: { employee_id: idStr('`employees.id`'), leave_type_id: idStr('`leave_types.id`'), year: int('Year'), allocated_days: num('Days allocated') }, example: { employee_id: 5, leave_type_id: 1, year: 2026, allocated_days: 15 } },
                        request_action: { summary: 'Approve or reject a Pending request', required: ['id', 'action'], props: { id: idStr('`leave_requests.id`'), action: str('Decision', { enum: ['approve', 'reject'] }) }, example: { id: 12, action: 'approve' } }
                    }, false),
                    responses: guarded({ '302': after('Done (or refused: the redirect carries `&err=...`). Redirects to the matching tab.', '/hr/leave_management.php?tab=requests&status=Pending') })
                })
            },
            '/hr/leave_request_action.php': {
                post: op(T.hrLeave, 'Approve or reject a request (orphaned form handler)', HR + ' (needs `leave_requests` approve)', 'guard', 'none',
                    '**Orphaned.** No page posts here any more (the live screen is `leave_management.php`), and the redirect after the action goes to `/hr/leave_request.php`, a file that does not exist, so the browser lands on a 404. Use `POST /api/leave_request_action.php` instead.', {
                    deprecated: true,
                    requestBody: form({ id: idStr('`leave_requests.id`'), action: str('Decision', { enum: ['approve', 'reject'] }) }, ['id', 'action'], { id: 12, action: 'approve' }),
                    responses: guarded({ '302': after('Done, but the redirect target `/hr/leave_request.php?status=Pending` does not exist (404).', '/hr/leave_request.php?status=Pending') })
                })
            },

            // ------------------------------------------------------------- Attendance & schedules
            '/hr/attendance.php': {
                get: op(T.hrAtt, 'Attendance (records, daily view, analytics) and live JSON', HRPAGE, 'role', 'na',
                    '`/hr/attendance_records.php` and `/hr/daily_attendance.php` are two-line wrappers that include this page with `view=records` / `view=daily`. With `ajax=live_state` it returns the analytics and records as JSON (used for polling and after realtime events `attendance.*`).', {
                    parameters: [
                        qp('view', 'Screen. The two wrapper files set it to `records` and `daily`'),
                        qp('tab', 'Tab within the screen'),
                        qp('date', 'Day (YYYY-MM-DD)', { type: 'string', format: 'date' }),
                        qp('month', 'Month (YYYY-MM)'),
                        qp('range', 'Date range mode'),
                        qp('q', 'Search name, code, department or status'),
                        qp('ajax', '`live_state` returns JSON', { type: 'string', enum: ['live_state'] })
                    ],
                    responses: roleGated({ '200': { description: 'HTML page, or JSON when `ajax=live_state`', content: Object.assign({}, htmlContent, json({ type: 'object', additionalProperties: true })) } })
                }),
                post: op(T.hrAtt, 'Log a punch for an employee, or export attendance as CSV', HRPAGE, 'role', 'none',
                    'Chosen by `att_action`. `log_punch` writes or updates the employee `attendance_records` row for the day; `export_csv` streams a CSV file for the chosen scope.', {
                    requestBody: multiForm('att_action', {
                        log_punch: { summary: 'Record a time-in, break or time-out for an employee', required: ['employee_id', 'punch_type'], props: { employee_id: idStr('`employees.id`'), work_date: dt('Day (default today)'), punch_type: str('Which punch', { enum: ['time_in', 'break_start', 'break_end', 'time_out'] }), punch_time: str('`HH:MM` or `HH:MM:SS` (default: now)') }, example: { employee_id: 5, work_date: '2026-11-27', punch_type: 'time_in', punch_time: '08:02' } },
                        export_csv: { summary: 'Download attendance as CSV', props: { export_scope: str('Scope', { enum: ['all', 'employee', 'department'], default: 'all' }), export_employee_id: int('Employee (scope `employee`)'), export_department: str('Department name (scope `department`)'), export_status: str('Optional extra filter on the attendance status (`all` = no filter)'), from_date: dt('From'), to_date: dt('To') }, example: { export_scope: 'all', from_date: '2026-11-01', to_date: '2026-11-30' } }
                    }, false),
                    responses: roleGated({ '200': { description: 'The page again with a message, or a CSV file for `export_csv`', content: Object.assign({}, htmlContent, { 'text/csv': { schema: { type: 'string' } } }) } })
                })
            },
            '/hr/attendance_records.php': {
                get: op(T.hrAtt, 'Attendance records (wrapper for attendance.php?view=records)', HRPAGE, 'role', 'na', 'Same parameters and responses as `GET /hr/attendance.php`.', { responses: roleGated({ '200': page('Records view') }) })
            },
            '/hr/daily_attendance.php': {
                get: op(T.hrAtt, 'Daily attendance (wrapper for attendance.php?view=daily)', HRPAGE, 'role', 'na', 'Same parameters and responses as `GET /hr/attendance.php`.', { responses: roleGated({ '200': page('Daily view') }) })
            },
            '/hr/attendance_reports.php': {
                get: op(T.hrAtt, 'Attendance anomaly reports (page, CSV, live JSON)', HRPAGE, 'role', 'na', null, {
                    parameters: [
                        qp('preset', 'Date preset', { type: 'string', default: 'custom' }),
                        qp('from_date', 'From (YYYY-MM-DD)', { type: 'string', format: 'date' }), qp('to_date', 'To (YYYY-MM-DD)', { type: 'string', format: 'date' }),
                        qp('department', 'Department name'), qp('employee_id', 'Employee id', { type: 'integer' }),
                        qp('anomaly_type', 'Type of anomaly'), qp('q', 'Search'),
                        qp('export', 'Download CSV', { type: 'string', enum: ['csv'] }),
                        qp('scope', 'CSV scope', { type: 'string', default: 'auto' }),
                        qp('export_type', 'CSV content', { type: 'string', enum: ['summary', 'anomalies', 'both'], default: 'both' }),
                        qp('ajax', '`live_state` returns JSON', { type: 'string', enum: ['live_state'] })
                    ],
                    responses: roleGated({ '200': { description: 'HTML, CSV or JSON', content: Object.assign({}, htmlContent, { 'text/csv': { schema: { type: 'string' } } }, json({ type: 'object', additionalProperties: true })) } })
                })
            },
            '/hr/late_absence_monitoring.php': {
                get: op(T.hrAtt, 'Late and absence monitoring (page, CSV, live JSON)', HRPAGE, 'role', 'na', 'Flags employees who reach the thresholds in `min_late` / `min_absent`.', {
                    parameters: [
                        qp('from_date', 'From (YYYY-MM-DD)', { type: 'string', format: 'date' }), qp('to_date', 'To (YYYY-MM-DD)', { type: 'string', format: 'date' }),
                        qp('department', 'Department name'), qp('employee_id', 'Employee id', { type: 'integer' }), qp('q', 'Search'),
                        qp('min_late', 'Flag after this many late arrivals', { type: 'integer', minimum: 1, default: 3 }),
                        qp('min_absent', 'Flag after this many absences', { type: 'integer', minimum: 1, default: 2 }),
                        qp('export', 'Download CSV', { type: 'string', enum: ['csv'] }), qp('scope', 'CSV scope', { type: 'string', default: 'auto' }),
                        qp('export_type', 'CSV content', { type: 'string', enum: ['summary', 'incidents', 'both'], default: 'both' }),
                        qp('ajax', '`live_state` returns JSON', { type: 'string', enum: ['live_state'] })
                    ],
                    responses: roleGated({ '200': { description: 'HTML, CSV or JSON', content: Object.assign({}, htmlContent, { 'text/csv': { schema: { type: 'string' } } }, json({ type: 'object', additionalProperties: true })) } })
                })
            },
            '/hr/schedule_management.php': {
                get: op(T.hrAtt, 'Work schedules (page or live JSON)', HRPAGE, 'role', 'na', null, {
                    parameters: [qp('ajax', '`live_schedule_state` returns JSON', { type: 'string', enum: ['live_schedule_state'] })],
                    responses: roleGated({ '200': { description: 'HTML, or JSON `{ok, kpis, schedules}`', content: Object.assign({}, htmlContent, json({ type: 'object', properties: { ok: { type: 'boolean', example: true }, kpis: { type: 'object', additionalProperties: true }, schedules: { type: 'array', items: { type: 'object', additionalProperties: true } } } })) } })
                }),
                post: op(T.hrAtt, 'Create, edit, duplicate, delete or assign a work schedule', HRPAGE, 'role', 'none', 'Chosen by `sm_action`.', {
                    requestBody: multiForm('sm_action', {
                        save_schedule: { summary: 'Create a schedule (or edit one when `schedule_id` is sent)', required: ['schedule_name'], props: { schedule_id: int('Existing schedule to edit (0 = new)'), schedule_name: str('Name'), work_days: str('Working days preset', { enum: ['Monday - Friday', 'Monday - Saturday', 'Saturday - Sunday', 'Monday - Sunday (7 Days)'], default: 'Monday - Friday' }), time_in: str('Start `HH:MM`', { default: '08:00' }), time_out: str('End `HH:MM`', { default: '17:00' }), break_time: str('Break label', { default: '12:00 PM - 01:00 PM' }), overtime_after_minutes: int('Overtime starts after this many minutes past the end', { minimum: 0 }), overtime_multiplier: num('Pay multiplier (1.0 to 3.0)', { minimum: 1, maximum: 3, default: 1.25 }), effective_date: dt('Effective from'), status: str('Status', { enum: ['Active', 'Inactive'], default: 'Active' }) }, example: { schedule_name: 'Office hours', work_days: 'Monday - Friday', time_in: '08:00', time_out: '17:00', break_time: '12:00 PM - 01:00 PM', overtime_multiplier: 1.25, status: 'Active' } },
                        duplicate_schedule: { summary: 'Copy a schedule', required: ['schedule_id'], props: { schedule_id: idStr('Schedule to copy') }, example: { schedule_id: 1 } },
                        delete_schedule: { summary: 'Delete a schedule', required: ['schedule_id'], props: { schedule_id: idStr('Schedule to delete') }, example: { schedule_id: 3 } },
                        assign_schedule: { summary: 'Assign a schedule to a department or one employee', required: ['shift_id'], props: { assign_mode: str('Target', { enum: ['department', 'employee'], default: 'department' }), department_name: str('Department (mode `department`)'), employee_id: int('Employee (mode `employee`)'), shift_id: idStr('Schedule id'), start_date: dt('Start date (default today)') }, example: { assign_mode: 'department', department_name: 'Information Technology', shift_id: 1, start_date: '2026-12-01' } }
                    }, false),
                    responses: roleGated({ '200': page('The page again with a message'), '302': to('Redirected back to the page after saving.', '/hr/schedule_management.php') })
                })
            },

            // ------------------------------------------------------------- Overtime
            '/hr/overtime.php': {
                get: op(T.hrOt, 'Overtime requests (page, payroll CSV, live JSON)', HRPAGE, 'role', 'na', null, {
                    parameters: [
                        qp('from', 'From (YYYY-MM-DD, default first of month)', { type: 'string', format: 'date' }), qp('to', 'To (YYYY-MM-DD, default end of month)', { type: 'string', format: 'date' }),
                        qp('status', 'Status filter', { type: 'string', default: 'all', enum: ['all', 'Pending', 'Approved', 'Rejected', 'Cancelled'] }),
                        qp('dept', 'Department name'),
                        qp('export', 'Payroll summary CSV', { type: 'string', enum: ['summary_csv'] }),
                        qp('ajax', '`live_state` returns JSON', { type: 'string', enum: ['live_state'] })
                    ],
                    responses: roleGated({ '200': { description: 'HTML, CSV (`export=summary_csv`) or JSON (`ajax=live_state`)', content: Object.assign({}, htmlContent, { 'text/csv': { schema: { type: 'string' } } }, json({ type: 'object', additionalProperties: true })) } })
                }),
                post: op(T.hrOt, 'Approve or reject an overtime request', HRPAGE, 'role', 'none',
                    'Send `ajax=1` (or the `X-Requested-With` header) to get the refreshed list as JSON `{ok: true, message, ...}`; failures return status 400 `{ok: false, error}`. Approved minutes are capped at 720.', {
                    requestBody: form({
                        hr_ot_action: str('Decision', { enum: ['approve', 'reject'] }), request_id: idStr('`overtime_requests.id`'),
                        approved_minutes: int('Minutes to approve (0-720, default: the requested minutes)', { minimum: 0, maximum: 720 }), ajax: str('`1` for JSON', { enum: ['1'] })
                    }, ['hr_ot_action', 'request_id'], { hr_ot_action: 'approve', request_id: 7, approved_minutes: 120, ajax: '1' }),
                    responses: roleGated({ '200': jsonResp('Done (`ajax=1`); also contains the refreshed state'), '400': okJson('Failed (`ajax=1`)', { ok: { type: 'boolean', example: false }, error: { type: 'string' } }) })
                })
            },

            // ------------------------------------------------------------- Payroll & benefits
            '/hr/payroll.php': {
                get: op(T.hrPay, 'Payroll (salaries, periods, payslips)', HR + ' (needs `payslips` edit, scope all)', 'guard', 'na', null, {
                    parameters: [
                        qp('tab', 'Which tab', { type: 'string', default: 'salaries' }),
                        qp('period_id', 'Payroll period to show', { type: 'integer' }),
                        qp('success', 'Success text to display (set by a redirect)')
                    ],
                    responses: guarded({ '200': page('Payroll') })
                }),
                post: op(T.hrPay, 'Payroll actions (salary, periods, payslips)', HR + ' (needs `payslips` edit, scope all)', 'guard', 'none',
                    '**Money moves through this endpoint and it has no CSRF token.** Chosen by the `form` field. A period normally goes Draft → payslips generated → payslips finalized → period Processed → Paid.', {
                    requestBody: multiForm('form', {
                        set_salary: { summary: 'Set an employee salary', required: ['employee_id', 'basic_salary'], props: { employee_id: idStr('`employees.id`'), pay_type: str('Pay type', { enum: ['Monthly', 'Daily', 'Hourly'], default: 'Monthly' }), basic_salary: num('Basic salary'), allowance: num('Allowance'), effective_date: dt('Effective date') }, example: { employee_id: 5, pay_type: 'Monthly', basic_salary: 30000, allowance: 2000, effective_date: '2026-12-01' } },
                        create_period: { summary: 'Create a payroll period', required: ['period_name', 'start_date', 'end_date', 'pay_date'], props: { period_name: str('Name'), start_date: dt('Start'), end_date: dt('End'), pay_date: dt('Pay date') }, example: { period_name: 'November 2026', start_date: '2026-11-01', end_date: '2026-11-30', pay_date: '2026-12-05' } },
                        generate_payslips: { summary: 'Generate draft payslips for a period', required: ['period_id'], props: { period_id: idStr('`payroll_periods.id`') }, example: { period_id: 3 } },
                        finalize_all_payslips: { summary: 'Finalize every draft payslip in a period', required: ['period_id'], props: { period_id: idStr('`payroll_periods.id`') }, example: { period_id: 3 } },
                        update_payslip_status: { summary: 'Change one payslip status', required: ['payslip_id', 'status'], props: { payslip_id: idStr('`payslips.id`'), status: str('New status. Only Draft → Finalized and Finalized → Paid are allowed', { enum: ['Finalized', 'Paid'] }), period_id: int('Period to return to') }, example: { payslip_id: 41, status: 'Paid', period_id: 3 } },
                        update_period_status: { summary: 'Change a period status', required: ['period_id', 'status'], props: { period_id: idStr('`payroll_periods.id`'), status: str('New status', { enum: ['Draft', 'Processed', 'Paid', 'Cancelled'] }) }, example: { period_id: 3, status: 'Processed' } }
                    }, false),
                    responses: guarded({ '302': after('Done: redirected to the payroll page (the message is in the query string).', '/hr/payroll.php?tab=periods&success=Saved'), '200': page('The page again with an error message') })
                })
            },
            '/hr/payslip_view.php': {
                get: op(T.hrPay, 'View any payslip', HR + ' (needs `payslips` view, scope all)', 'guard', 'na', 'Printable payslip with earnings, deductions and net pay.', {
                    parameters: [qp('id', 'Payslip id (`payslips.id`)', { type: 'integer', minimum: 1 }, { required: true })],
                    responses: guarded({ '200': page('Payslip') })
                })
            },
            '/hr/benefits.php': {
                get: op(T.hrPay, 'Benefits and final settlement', HRPAGE, 'role', 'na', null, {
                    parameters: [qp('tab', 'Which tab', { type: 'string', default: 'active_benefits' })],
                    responses: roleGated({ '200': page('Benefits') })
                }),
                post: op(T.hrPay, 'Benefit plans, assignments and separation settlements', HRPAGE, 'role', 'none', 'Chosen by the `form` field.', {
                    requestBody: multiForm('form', {
                        create_plan: { summary: 'Create a benefit plan', required: ['plan_name'], props: { plan_name: str('Plan name'), category: str('Category', { default: 'Allowance' }), default_amount: num('Default amount', { minimum: 0 }), is_taxable: str('Send any value to mark taxable'), min_tenure_months: int('Months of service required', { minimum: 0 }) }, example: { plan_name: 'Rice subsidy', category: 'Allowance', default_amount: 1500, min_tenure_months: 3 } },
                        assign_benefit: { summary: 'Give a plan to an employee', required: ['employee_id', 'benefit_plan_id'], props: { employee_id: idStr('`employees.id`'), benefit_plan_id: idStr('Plan id'), custom_amount: num('Override the plan amount'), effective_date: dt('Effective date'), apply_tenure_rule: str('Send any value to enforce the tenure rule'), notes: str('Notes') }, example: { employee_id: 5, benefit_plan_id: 2, effective_date: '2026-12-01' } },
                        toggle_benefit_status: { summary: 'Activate or stop an assigned benefit', required: ['eb_id', 'status'], props: { eb_id: idStr('Assigned-benefit id'), status: str('Status', { default: 'Active' }) }, example: { eb_id: 9, status: 'Inactive' } },
                        compute_separation: { summary: 'Compute a final settlement for a leaving employee', required: ['employee_id'], props: { employee_id: idStr('`employees.id`'), separation_type: str('Reason', { default: 'Resignation' }), hire_date: dt('Hire date'), last_working_day: dt('Last working day'), unpaid_days: num('Unpaid days', { minimum: 0 }), unused_leave_days: num('Unused leave days to pay out', { minimum: 0 }), ytd_basic_pay: num('Year-to-date basic pay', { minimum: 0 }), extra_gratuity: num('Extra gratuity', { minimum: 0 }), tax_refund: num('Tax refund', { minimum: 0 }), deductions: num('Other deductions', { minimum: 0 }), notes: str('Notes') }, example: { employee_id: 5, separation_type: 'Resignation', last_working_day: '2026-12-31', unused_leave_days: 4, ytd_basic_pay: 330000 } },
                        update_settlement_status: { summary: 'Move a settlement through clearance and payment', required: ['sep_id', 'status'], props: { sep_id: idStr('Settlement id'), status: str('Status', { default: 'Pending_Clearance' }) }, example: { sep_id: 2, status: 'Paid' } }
                    }, false),
                    responses: roleGated({ '200': page('The page again with a message'), '302': to('Redirected back to the benefits page.', '/hr/benefits.php') })
                })
            },

            // ------------------------------------------------------------- Recruitment & onboarding
            '/hr/recruitment.php': {
                get: op(T.hrRec, 'Recruitment pipeline (page or live JSON)', HRPAGE, 'role', 'na', 'Vacancies, applicants and interviews. `ajax=live_state` returns the whole pipeline for polling.', {
                    parameters: [qp('tab', 'Which tab', { type: 'string', default: 'interviews' }), qp('ajax', '`live_state` returns JSON', { type: 'string', enum: ['live_state'] })],
                    responses: roleGated({ '200': { description: 'HTML, or JSON `{ok, server_time, pipeline}`', content: Object.assign({}, htmlContent, json({ type: 'object', properties: { ok: { type: 'boolean', example: true }, server_time: { type: 'string' }, pipeline: { type: 'object', additionalProperties: true } } })) } })
                }),
                post: op(T.hrRec, 'Schedule an interview, move a candidate, or post a job', HRPAGE, 'role', 'none',
                    'Always answers JSON. Chosen by `rec_ajax`. Emails go through the configured SMTP account. Publishes realtime events `recruitment.interview_scheduled`, `recruitment.stage_updated`, `recruitment.hired`, `recruitment.rejected`, `recruitment.vacancy_created` and `onboarding_updated`.', {
                    requestBody: multiForm('rec_ajax', {
                        schedule_interview: { summary: 'Schedule an interview (and email the candidate)', required: ['candidate_id', 'interview_at'], props: { candidate_id: idStr('`job_applicants.id`'), interview_at: str('Date and time, `YYYY-MM-DDTHH:MM`'), interview_mode: str('Mode', { default: 'Online / Video Call' }), interview_location: str('Location or link'), interviewer_name: str('Interviewer'), interview_notes: str('Notes'), candidate_email: str('Override email', { format: 'email' }), send_email: str('`1` to email the candidate', { enum: ['0', '1'], default: '1' }) }, example: { candidate_id: 4, interview_at: '2026-12-02T10:00', interview_mode: 'Online / Video Call', interviewer_name: 'Ana Cruz', send_email: '1' } },
                        move_stage: { summary: 'Move a candidate to another stage (Hired creates an onboarding record)', required: ['candidate_id', 'stage'], props: { candidate_id: idStr('`job_applicants.id`'), stage: str('Stage name, for example `Applied`, `Interview`, `Hired`, `Rejected`', { default: 'Interview' }), decision_notes: str('Decision notes'), send_email: str('`1` to email the candidate', { enum: ['0', '1'], default: '1' }) }, example: { candidate_id: 4, stage: 'Hired', send_email: '1' } },
                        post_job: { summary: 'Open a vacancy (appears on /careers.php)', required: ['title'], props: { title: str('Job title'), department: str('Department', { default: 'General' }), employment_type: str('Employment type', { default: 'Full-time' }), openings: int('Number of openings', { minimum: 1, default: 1 }), description: str('Description') }, example: { title: 'QA Engineer', department: 'Information Technology', employment_type: 'Full-time', openings: 2, description: 'Test automation' } }
                    }, false),
                    responses: roleGated({ '200': jsonResp('Done'), '400': okJson('Failed', { ok: { type: 'boolean', example: false }, error: { type: 'string' } }) })
                })
            },
            '/hr/onboarding.php': {
                get: op(T.hrRec, 'Onboarding board (page or live JSON): NO LOGIN CHECK', 'everyone (see warning)', 'none', 'na',
                    '**Security warning.** The file loads `guard.php` (which only defines functions) but never calls `require_access()` or checks the session, so **it answers without any login**. `?api=live_state` returns every onboarding record (names, emails, department, job title). Verify with `curl -i http://localhost:8000/hr/onboarding.php?api=live_state` while signed out. Fix: add `require_access(\'employee_onboarding\', \'view\', \'all\', [\'admin\', \'hr\']);` at the top.', {
                    parameters: [qp('api', '`live_state` returns the onboarding payload as JSON', { type: 'string', enum: ['live_state'] })],
                    responses: { '200': { description: 'HTML, or the JSON payload when `api=live_state`', content: Object.assign({}, htmlContent, json({ type: 'object', additionalProperties: true })) } }
                }),
                post: op(T.hrRec, 'Onboarding actions: NO LOGIN CHECK', 'everyone (see warning)', 'none', 'none',
                    '**Security warning:** no authentication at all (see the GET). Chosen by `onb_action`. Send `ajax=1` for JSON. Emails the new hire when a schedule is saved with `send_email=1`.', {
                    requestBody: multiForm('onb_action', {
                        toggle_step: { summary: 'Tick or untick an onboarding step', required: ['onb_id', 'step_col'], props: { onb_id: idStr('`employee_onboarding.id`'), step_col: str('Step', { enum: ['step_info', 'step_documents', 'step_orientation', 'step_policy'] }), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { onb_id: 3, step_col: 'step_documents', ajax: '1' } },
                        save_schedule: { summary: 'Schedule the orientation session', required: ['onb_id', 'orientation_at'], props: { onb_id: idStr('`employee_onboarding.id`'), orientation_at: str('Date and time'), orientation_room: str('Room'), facilitator_employee_id: int('Facilitator (`employees.id`)'), facilitator_name: str('Facilitator name'), buddy_name: str('Buddy'), employee_email: str('Override email', { format: 'email' }), send_email: str('`1` to email the employee', { enum: ['0', '1'], default: '1' }), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { onb_id: 3, orientation_at: '2026-12-02T09:00', orientation_room: 'Room 2', facilitator_name: 'Ana Cruz', send_email: '1', ajax: '1' } },
                        door_mark_present: { summary: 'Mark the new hire present at the door check-in', required: ['onb_id'], props: { onb_id: idStr('`employee_onboarding.id`'), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { onb_id: 3, ajax: '1' } },
                        door_undo_present: { summary: 'Undo the door check-in', required: ['onb_id'], props: { onb_id: idStr('`employee_onboarding.id`'), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { onb_id: 3, ajax: '1' } }
                    }, false),
                    responses: { '200': { description: 'HTML or JSON (`ajax=1`)', content: Object.assign({}, htmlContent, json({ type: 'object', additionalProperties: true })) } }
                })
            },
            '/hr/onboarding_documents.php': {
                get: op(T.hrRec, 'Pre-employment documents form: NO LOGIN CHECK', 'everyone (see warning)', 'none', 'na',
                    '**Security warning.** Same problem as `onboarding.php`: no authentication, and this page lists government ID, SSS, PhilHealth, Pag-IBIG and TIN numbers.', {
                    parameters: [qp('onb_id', 'Pre-select an onboarding record', { type: 'integer' })],
                    responses: { '200': page('Form') }
                }),
                post: op(T.hrRec, 'Save pre-employment documents: NO LOGIN CHECK', 'everyone (see warning)', 'none', 'none',
                    '**Security warning:** no authentication, so anyone can write government ID numbers into an onboarding record. Always answers JSON.', {
                    requestBody: form({
                        action: str('Must be `save_pre_employment_docs`', { enum: ['save_pre_employment_docs'] }), onboarding_id: idStr('`employee_onboarding.id`'),
                        gov_id_type: str('Government ID type'), gov_id_number: str('Government ID number'), gov_id_verified: str('Any non-empty value = verified'),
                        clearance_type: str('Clearance type'), clearance_ref: str('Clearance reference'), clearance_verified: str('Any non-empty value = verified'),
                        job_offer_signed_date: dt('Date the job offer was signed'), job_offer_verified: str('Any non-empty value = verified'),
                        sss_number: str('SSS number'), philhealth_number: str('PhilHealth number'), pagibig_number: str('Pag-IBIG number'), tin_number: str('TIN'),
                        emergency_contact_name: str('Emergency contact'), emergency_contact_phone: str('Emergency phone'), remarks: str('Remarks')
                    }, ['action', 'onboarding_id'], { action: 'save_pre_employment_docs', onboarding_id: 3, gov_id_type: 'UMID', gov_id_number: '0000-0000000-0', gov_id_verified: '1' }),
                    responses: { '200': jsonResp('Saved') }
                })
            },

            // ------------------------------------------------------------- Promotions
            '/hr/promotion_requests.php': {
                get: op(T.hrRep, 'Promotion requests awaiting HR', HR + ' (needs `employee_records` view, scope all)', 'guard', 'na', 'Requests recommended by team leaders / managers (see `/employee/promotion_requests.php`).', { responses: guarded({ '200': page('Promotion requests') }) }),
                post: op(T.hrRep, 'Approve or reject a promotion request', HR, 'guard', 'token', 'Approving changes the employee rank. A rejection requires remarks.', {
                    requestBody: csrfForm({ request_id: idStr('`promotion_requests.id`'), decision: str('Decision', { enum: ['approve', 'reject'] }), remarks: str('Remarks (required for a rejection)') }, ['request_id', 'decision'], { request_id: 2, decision: 'approve', remarks: '' }),
                    responses: guarded({ '200': page('The page again with a success or error message') })
                })
            }
        };

        // =====================================================================
        // Employee portal and Manager portal
        // =====================================================================
        const EMP = '`employee`';
        const RANK = '`employee` with rank `team_leader` or `manager`';
        const lockStatus = okJson('Whether the attendance / leave screens are locked until the new-hire orientation is attended', {
            ok: { type: 'boolean', example: true }, locked: { type: 'boolean', example: false }, message: { type: 'string' }, serverTime: { type: 'string', example: '09:30:15 AM' }
        });
        const empPaths = {
            '/employee/dashboard.php': {
                get: op(T.empMe, 'Employee dashboard', EMP, 'guard', 'na', 'Leave balances, attendance summary, realtime notices.', { responses: guarded({ '200': page('Dashboard') }) })
            },
            '/employee/profile.php': {
                get: op(T.empMe, 'My profile page', EMP + ' (needs `employee_records` view, scope own)', 'guard', 'na', 'Shows the signed-in employee only. The edit and photo forms use the REST endpoints under `/api/me/`.', {
                    parameters: [qp('avatar', 'Result flag set by the photo upload redirect', { type: 'string' })],
                    responses: guarded({ '200': page('Profile') })
                })
            },
            '/employee/upload_avatar.php': {
                post: op(T.empMe, 'Upload my profile photo (form)', EMP + ' (needs `employee_records` edit, scope own)', 'guard', 'none',
                    'Form twin of `POST /api/me/avatar.php`. Always redirects to the profile with `?avatar=<status>`.', {
                    requestBody: { required: true, content: { 'multipart/form-data': { schema: { type: 'object', required: ['avatar'], properties: { avatar: { type: 'string', format: 'binary', description: 'JPG, PNG, GIF or WEBP, at most 3 MB' } } } } } },
                    responses: guarded({ '302': after('Done (or failed): the `avatar` query value tells which.', '/employee/profile.php?avatar=ok') })
                })
            },
            '/employee/settings.php': {
                get: op(T.empMe, 'Account settings', EMP, 'guard', 'na', null, { responses: guarded({ '200': page('Settings') }) }),
                post: op(T.empMe, 'Change my password (form)', EMP, 'guard', 'none',
                    'Form twin of `POST /api/me/password.php`.', {
                    requestBody: form({ action: str('Must be `change_password`', { enum: ['change_password'] }), current_password: str('Current password', { format: 'password' }), new_password: str('New password', { format: 'password' }), confirm_password: str('Repeat the new password', { format: 'password' }) }, ['action', 'current_password', 'new_password', 'confirm_password']),
                    responses: guarded({ '200': page('The page again with a success or error message') })
                })
            },
            '/employee/payslips.php': {
                get: op(T.empMe, 'My payslips', EMP + ' (needs `payslips` view, scope own)', 'guard', 'na', null, { responses: guarded({ '200': page('Payslip list') }) })
            },
            '/employee/payslip_view.php': {
                get: op(T.empMe, 'View one of my payslips', EMP + ' (needs `payslips` view, scope own)', 'guard', 'na',
                    'Returns 404 for a payslip that is not yours, exactly like a missing id.', {
                    parameters: [qp('id', 'Payslip id (`payslips.id`)', { type: 'integer', minimum: 1 }, { required: true })],
                    responses: guarded({ '200': page('Payslip'), '302': to('Missing id: sent to the payslip list. (Also used for the login redirect.)', '/employee/payslips.php'), '404': { description: 'Plain text `Payslip not found or access denied.`' } })
                })
            },
            '/employee/leave_balance.php': {
                get: op(T.empLeave, 'Leave balance (unfinished page): NO LOGIN CHECK', 'everyone', 'none', 'na',
                    'A half-written page (a bare HTML shell titled "Document") that starts a session and includes the model classes but checks no login. It shows no data today. **Delete or finish it.**', {
                    deprecated: true, responses: { '200': page('Mostly empty HTML') }
                })
            },
            '/employee/file_leave.php': {
                get: op(T.empLeave, 'File-leave form', EMP + ' (needs `leave_requests` submit, scope own)', 'guard', 'na',
                    '`api=orientation_lock_status` returns whether new-hire orientation currently blocks leave filing.', {
                    parameters: [qp('api', 'Return the orientation lock state as JSON', { type: 'string', enum: ['orientation_lock_status'] })],
                    responses: guarded({ '200': { description: 'HTML form, or JSON when `api=orientation_lock_status`', content: Object.assign({}, htmlContent, json(lockStatus.content['application/json'].schema)) } })
                }),
                post: op(T.empLeave, 'File a leave request (form)', EMP + ' (needs `leave_requests` submit, scope own)', 'guard', 'none',
                    'Form twin of `POST /api/me/leave_requests.php` (one request per 24 hours; start date cannot be in the past). Publishes `leave.filed` to HR in realtime. The result is shown on the same page.', {
                    requestBody: form({
                        action: str('Must be `request_leave`', { enum: ['request_leave'] }), form_action: str('`submit` (default) files the request; `continue` is the form confirm step', { enum: ['submit', 'continue'], default: 'submit' }),
                        leave_type_id: idStr('`leave_types.id`'), other_leave_type: str('Custom leave type name instead of `leave_type_id`'),
                        start_date: dt('First day (today or later)'), end_date: dt('Last day'), reason: str('Reason')
                    }, ['action', 'start_date', 'end_date', 'reason'], { action: 'request_leave', form_action: 'submit', leave_type_id: 1, start_date: '2026-12-01', end_date: '2026-12-03', reason: 'Family vacation' }),
                    responses: guarded({ '200': page('The page again with a success or error message'), '302': to('Not signed in as an employee: sent to the login page.', '/authentication/login.php') })
                })
            },
            '/employee/leave_history.php': {
                get: op(T.empLeave, 'My leave history', EMP + ' (needs `leave_requests` view, scope own)', 'guard', 'na', null, {
                    parameters: [qp('status', 'Status filter', { type: 'string', default: 'all' }), qp('type', 'Leave type filter', { type: 'string', default: 'all' }), qp('year', 'Year filter', { type: 'string', default: 'all' }), qp('q', 'Search the reason')],
                    responses: guarded({ '200': page('History table') })
                }),
                post: op(T.empLeave, 'Cancel one of my Pending requests (form)', EMP + ' (needs `leave_requests` submit)', 'guard', 'none',
                    'Form twin of `POST /api/me/leave_request_cancel.php`.', {
                    requestBody: form({ action: str('Must be `cancel_request`', { enum: ['cancel_request'] }), request_id: idStr('`leave_requests.id`') }, ['action', 'request_id'], { action: 'cancel_request', request_id: 12 }),
                    responses: guarded({ '200': page('The page again with a message'), '302': to('Not signed in as an employee: sent to the login page.', '/authentication/login.php') })
                })
            },
            '/employee/attendance.php': {
                get: op(T.empAtt, 'My attendance (page or orientation-lock JSON)', EMP + ' (needs `attendance` view, scope own)', 'guard', 'na', null, {
                    parameters: [
                        qp('start', 'Table range start (YYYY-MM-DD)', { type: 'string', format: 'date' }), qp('end', 'Table range end (YYYY-MM-DD)', { type: 'string', format: 'date' }),
                        qp('api', 'Return the orientation lock state as JSON', { type: 'string', enum: ['orientation_lock_status'] })
                    ],
                    responses: guarded({ '200': { description: 'HTML, or JSON when `api=orientation_lock_status`', content: Object.assign({}, htmlContent, json(lockStatus.content['application/json'].schema)) } })
                }),
                post: op(T.empAtt, 'Clock in, start a break, or clock out', EMP + ' (needs `attendance` edit, scope own)', 'guard', 'none',
                    'Records a punch for the signed-in employee at the **server time** and publishes the realtime events `attendance.time_in`, `attendance.break_time` and `attendance.time_out` to `hr` and `employee:<id>`. New hires are blocked until orientation is attended.', {
                    requestBody: form({ action: str('Which punch', { enum: ['time_in', 'break_time', 'time_out'] }) }, ['action'], { action: 'time_in' }),
                    responses: guarded({ '200': page('The page again with a message (for example the punch time, or why it was refused)') })
                })
            },
            '/employee/overtime.php': {
                get: op(T.empAtt, 'My overtime (page or live JSON)', EMP + ' (signed-in session only)', 'user', 'na', null, {
                    parameters: [qp('ajax', '`live_state` returns the list as JSON', { type: 'string', enum: ['live_state'] })],
                    responses: { '302': to('Not signed in: sent to the login page.', '/authentication/login.php'), '200': { description: 'HTML, or JSON when `ajax=live_state`', content: Object.assign({}, htmlContent, json({ type: 'object', additionalProperties: true })) } }
                }),
                post: op(T.empAtt, 'Request or cancel overtime', EMP + ' (signed-in session only)', 'user', 'none',
                    'Chosen by `ot_action`. Overlapping Pending/Approved requests on the same day are refused. Send `ajax=1` for JSON (400 with `{ok: false, error}` on failure).', {
                    requestBody: multiForm('ot_action', {
                        submit_ot: { summary: 'Request overtime', required: ['work_date', 'start_time', 'end_time', 'reason'], props: { work_date: dt('Day worked'), start_time: str('`HH:MM`'), end_time: str('`HH:MM`'), ot_type: str('Overtime type', { default: 'Regular Day' }), reason: str('Reason (required)'), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { work_date: '2026-11-27', start_time: '17:00', end_time: '19:00', ot_type: 'Regular Day', reason: 'Month-end close', ajax: '1' } },
                        cancel_ot: { summary: 'Cancel my own Pending request', required: ['request_id'], props: { request_id: idStr('`overtime_requests.id`'), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { request_id: 7, ajax: '1' } }
                    }, false),
                    responses: { '200': { description: 'HTML, or JSON `{ok: true, ...}` with `ajax=1`', content: Object.assign({}, htmlContent, json({ type: 'object', additionalProperties: true })) }, '400': okJson('Failed (`ajax=1`)', { ok: { type: 'boolean', example: false }, error: { type: 'string' } }) }
                })
            },
            '/employee/onboarding.php': {
                get: op(T.empMe, 'My onboarding checklist (page or live JSON)', EMP + ' (and `hr`, `admin`, `manager`, `facilitator` session roles see the facilitator queue)', 'role', 'na',
                    'Checks only the session role (no database re-check).', {
                    parameters: [qp('api', '`live_state` returns the checklist as JSON', { type: 'string', enum: ['live_state'] })],
                    responses: { '200': { description: 'HTML, or JSON when `api=live_state`', content: Object.assign({}, htmlContent, json({ type: 'object', additionalProperties: true })) } }
                }),
                post: op(T.empAtt, 'Acknowledge policies or mark orientation attendance', EMP + ' / facilitator', 'role', 'none', 'Chosen by `emp_onb_action`. Send `ajax=1` for JSON.', {
                    requestBody: multiForm('emp_onb_action', {
                        acknowledge_policies: { summary: 'Acknowledge the three policies', required: ['pol_handbook', 'pol_conduct', 'pol_privacy'], props: { pol_handbook: str('Present = acknowledged'), pol_conduct: str('Present = acknowledged'), pol_privacy: str('Present = acknowledged'), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { pol_handbook: 'on', pol_conduct: 'on', pol_privacy: 'on', ajax: '1' } },
                        facilitator_mark_attended: { summary: 'Facilitator confirms a new hire attended orientation', required: ['target_onb_id'], props: { target_onb_id: idStr('`employee_onboarding.id`'), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { target_onb_id: 3, ajax: '1' } },
                        facilitator_unmark_attended: { summary: 'Facilitator undoes attendance', required: ['target_onb_id'], props: { target_onb_id: idStr('`employee_onboarding.id`'), ajax: str('`1` for JSON', { enum: ['1'] }) }, example: { target_onb_id: 3, ajax: '1' } }
                    }, false),
                    responses: { '200': { description: 'JSON (`ajax=1`) or the page', content: Object.assign({}, htmlContent, json({ type: 'object', additionalProperties: true })) }, '302': to('Not AJAX: back to the checklist.', 'onboarding.php') }
                })
            },
            '/employee/team.php': {
                get: op(T.empTeam, 'My team', RANK, 'guard', 'na', 'People who report to the signed-in team leader / manager. Other ranks get a 403 page.', { responses: guarded({ '200': page('Team list') }) })
            },
            '/employee/team_leave.php': {
                get: op(T.empTeam, 'Team leave requests', RANK, 'guard', 'na', null, { responses: guarded({ '200': page('Team leave') }) }),
                post: op(T.empTeam, 'Approve or reject a team member request', RANK, 'guard', 'token', 'Only requests from people who report to you are accepted.', {
                    requestBody: csrfForm({ request_id: idStr('`leave_requests.id`'), decision: str('Decision', { enum: ['approve', 'reject'] }) }, ['request_id', 'decision'], { request_id: 12, decision: 'approve' }),
                    responses: guarded({ '200': page('The page again with a success or error message') })
                })
            },
            '/employee/promotion_requests.php': {
                get: op(T.empTeam, 'Promotion recommendations', RANK, 'guard', 'na', null, { responses: guarded({ '200': page('Recommendations') }) }),
                post: op(T.empTeam, 'Recommend a promotion, or decide on one', RANK, 'guard', 'token',
                    'Two forms on one page, told apart by which button name is present: `submit_recommendation` (a team leader recommends someone) or `manager_decision` (a manager approves or rejects).', {
                    requestBody: {
                        required: true,
                        content: {
                            [FORM]: {
                                schema: {
                                    oneOf: [
                                        { title: 'submit_recommendation', type: 'object', required: ['csrf', 'submit_recommendation', 'employee_id', 'recommended_rank', 'reason'], properties: { csrf: csrfField, submit_recommendation: str('Any value'), employee_id: idStr('`employees.id` being recommended'), recommended_rank: str('Rank proposed', { enum: ['team_leader', 'manager'] }), reason: str('Why'), effective_date: dt('Proposed effective date') } },
                                        { title: 'manager_decision', type: 'object', required: ['csrf', 'manager_decision', 'request_id'], properties: { csrf: csrfField, manager_decision: str('Decision', { enum: ['approve', 'reject'] }), request_id: idStr('`promotion_requests.id`'), remarks: str('Remarks') } }
                                    ]
                                },
                                examples: {
                                    submit_recommendation: { summary: 'A team leader recommends a team member', value: { csrf: '<session csrf token>', submit_recommendation: '1', employee_id: 5, recommended_rank: 'team_leader', reason: 'Led the Q3 release', effective_date: '2027-01-01' } },
                                    manager_decision: { summary: 'A manager approves or rejects a recommendation', value: { csrf: '<session csrf token>', manager_decision: 'approve', request_id: 2, remarks: 'Well deserved' } }
                                }
                            }
                        }
                    },
                    responses: guarded({ '200': page('The page again with a success or error message') })
                })
            }
        };

        const mgrPaths = {
            '/manager/dashboard.php': {
                get: op(T.mgr, 'Manager dashboard', 'session role `manager` (legacy)', 'guard', 'na',
                    '**Legacy.** These four pages require the **account role** `manager`, but accounts are created with roles `admin`, `hr` or `employee` only (manager is now a *rank*; see `/employee/team.php`), so nobody normally reaches them.', { responses: guarded({ '200': page('Dashboard') }) })
            },
            '/manager/team.php': {
                get: op(T.mgr, 'Manager: my team', 'session role `manager` (legacy)', 'guard', 'na', 'Same legacy caveat as the manager dashboard.', { responses: guarded({ '200': page('Team') }) })
            },
            '/manager/attendance.php': {
                get: op(T.mgr, 'Manager: team attendance', 'session role `manager` (legacy)', 'guard', 'na', 'Same legacy caveat as the manager dashboard.', { responses: guarded({ '200': page('Team attendance') }) })
            },
            '/manager/leave_requests.php': {
                get: op(T.mgr, 'Manager: team leave requests', 'session role `manager` (legacy)', 'guard', 'na', 'Same legacy caveat as the manager dashboard.', { responses: guarded({ '200': page('Team leave requests') }) }),
                post: op(T.mgr, 'Manager: approve or reject a team request', 'session role `manager` (legacy)', 'guard', 'token', 'Same legacy caveat. Current team leaders and managers use `/employee/team_leave.php`.', {
                    requestBody: csrfForm({ id: idStr('`leave_requests.id`'), action: str('Decision', { enum: ['approve', 'reject'] }) }, ['id', 'action'], { id: 12, action: 'approve' }),
                    responses: guarded({ '200': page('The page again with a message') })
                })
            }
        };

        // =====================================================================
        // Realtime server (Node, port 8090) and Monitoring (exporter, port 9091)
        // =====================================================================
        const RT_SERVER = [{ url: 'http://localhost:8090', description: 'Realtime server (Docker / Terraform stack)' }];
        const EXPORTER_SERVER = [{ url: 'http://localhost:9091', description: 'hris-exporter container (published to localhost only)' }];
        const rtPaths = {
            '/ws': {
                servers: RT_SERVER,
                get: {
                    tags: [T.rt], summary: 'WebSocket: live events', security: [],
                    description: 'Open `ws://localhost:8090/ws?token=<token>` (not testable from Swagger UI). The token comes from `GET /api/realtime_token.php` and is valid for 5 minutes; it names the channels the socket may hear (`hr`, `employee:<id>`).\n\n' +
                        'The server first sends `{"type":"hello","role":...,"channels":[...]}`. After that it only **pushes** JSON events `{type, ...data}`; anything the browser sends is ignored. Dead sockets are dropped by ping/pong.\n\n' +
                        '**Event types published by the application:**\n\n' +
                        '| Event | Published when | Channels |\n|---|---|---|\n' +
                        '| `leave.filed`, `leave.cancelled`, `leave.approved`, `leave.rejected` | a leave request changes (pages and REST) | `hr`, `employee:<owner>` |\n' +
                        '| `attendance.time_in`, `attendance.break_time`, `attendance.time_out` | an employee punches | `hr`, `employee:<id>` |\n' +
                        '| `recruitment.applicant_submitted` | someone applies on /careers.php | `hr` |\n' +
                        '| `recruitment.interview_scheduled`, `recruitment.stage_updated`, `recruitment.hired`, `recruitment.rejected`, `recruitment.vacancy_created` | HR works the pipeline | `hr` |\n' +
                        '| `onboarding_updated` | an onboarding record changes | `hr` |\n\n' +
                        'The server answers the upgrade with 404 (wrong path), 403 (origin not in the `ALLOWED_ORIGINS` list, when one is configured) or 401 (bad or expired token).',
                    parameters: [qp('token', 'Connection token from `GET /api/realtime_token.php`: `base64url(claims).base64url(HMAC-SHA256)`', { type: 'string' }, { required: true })],
                    responses: { '101': { description: 'Switching Protocols: the socket is open' }, '401': { description: 'Missing, forged or expired token' }, '403': { description: 'Origin not allowed' }, '404': { description: 'Path is not `/ws`' } }
                }
            },
            '/publish': {
                servers: RT_SERVER,
                post: {
                    tags: [T.rt], summary: 'Publish an event (PHP to realtime server)', security: [],
                    description: '**Server-to-server only.** PHP (`classes/Realtime.php`) posts here to fan an event out to connected sockets. There is no cookie or user login: the request must carry `X-HRIS-Signature: sha256=<hex HMAC-SHA256 of the raw body>`, computed with the shared secret (`HRIS_REALTIME_SECRET`, generated by Terraform and written to `config/realtime.json`). The message `ts` must be within 300 seconds of the server clock (replay protection); the body is limited to 64 KB.\n\n' +
                        'Rejected calls increase `hris_realtime_publish_rejected_total`.',
                    parameters: [{ name: 'X-HRIS-Signature', in: 'header', required: true, description: '`sha256=` + hex HMAC-SHA256 of the raw request body', schema: { type: 'string', example: 'sha256=9f2c...' } }],
                    requestBody: {
                        required: true,
                        content: { 'application/json': { schema: { type: 'object', required: ['ts', 'channels', 'event'], properties: { ts: { type: 'integer', description: 'Unix seconds', example: 1764500000 }, channels: { type: 'array', items: { type: 'string', example: 'employee:5' }, description: '`hr` or `employee:<id>`' }, event: { type: 'object', description: 'Delivered as-is to the sockets', example: { type: 'leave.filed', request_id: 12 } } } } } }
                    },
                    responses: {
                        '202': okJson('Accepted', { ok: { type: 'boolean', example: true }, delivered: { type: 'integer', example: 2, description: 'How many sockets received it' } }),
                        '400': okJson('Invalid JSON or message', { ok: { type: 'boolean', example: false }, error: { type: 'string', example: 'invalid message' } }),
                        '401': okJson('Bad signature', { ok: { type: 'boolean', example: false }, error: { type: 'string', example: 'bad signature' } }),
                        '413': okJson('Body too large', { ok: { type: 'boolean', example: false }, error: { type: 'string' } })
                    }
                }
            },
            '/health': {
                servers: RT_SERVER,
                get: {
                    tags: [T.rt], summary: 'Realtime server health', security: [],
                    description: 'Unauthenticated liveness probe (the port is bound to 127.0.0.1).',
                    responses: { '200': okJson('Server is up', { status: { type: 'string', example: 'ok' }, connections: { type: 'integer', example: 3 } }) }
                }
            },
            '/metrics': {
                servers: RT_SERVER,
                get: {
                    tags: [T.rt], summary: 'Prometheus metrics of the realtime server', security: [],
                    description: 'Prometheus text format, scraped by the `hris_realtime` job. Series: `hris_realtime_connections{role}`, `hris_realtime_events_total{type}`, `hris_realtime_deliveries_total`, `hris_realtime_auth_failures_total`, `hris_realtime_publish_rejected_total`.',
                    responses: { '200': { description: 'Prometheus exposition format', content: { 'text/plain': { schema: { type: 'string' }, example: '# TYPE hris_realtime_connections gauge\nhris_realtime_connections{role="hr"} 1\nhris_realtime_connections{role="employee"} 4' } } } }
                }
            }
        };
        const monPaths = {
            '/monitoring/metrics.php': {
                servers: EXPORTER_SERVER,
                get: {
                    tags: [T.mon], summary: 'HRIS application metrics (Prometheus exporter)', security: [],
                    description: 'Served by the `hris-exporter` container on port 9091 and scraped by Prometheus every 30 seconds. **Not available on the normal site**: `.htaccess` blocks `/monitoring/` on port 8000. Only requests from localhost or private networks are answered (403 otherwise).\n\n' +
                        'Contains employee, leave, attendance, overtime, payroll, recruitment, security, backup and scheduler gauges plus MySQL health. See `MONITORING-GUIDE.md` for the full list.',
                    responses: {
                        '200': { description: 'Prometheus exposition format', content: { 'text/plain': { schema: { type: 'string' }, example: '# HELP hris_employees_total Total number of employees in the system\n# TYPE hris_employees_total gauge\nhris_employees_total 300' } } },
                        '403': { description: 'Caller is outside the allowed private networks (plain text `403 Forbidden`)' }
                    }
                }
            }
        };

        // =====================================================================
        // Components
        // =====================================================================
        const restResponses = {
                        BadRequest: { description: 'Invalid query parameter or request body', content: json(schema('Error')) },
                        Unauthorized: { description: 'Not signed in, or the account is inactive', content: json(schema('Error')) },
                        Forbidden: { description: 'Role not allowed, cross-site request, or field not editable by this role', content: json(schema('Error')) },
                        NotFound: { description: 'Not found', content: json(schema('Error')) },
                        Conflict: { description: 'The record is not in a state that allows this action', content: json(schema('Error')) },
                        TooLarge: { description: 'Upload or body too large', content: json(schema('Error')) },
                        UnsupportedMediaType: { description: 'Wrong Content-Type or file type', content: json(schema('Error')) },
                        ValidationError: { description: 'Validation failed; `errors` lists the problem with each field', content: json(schema('Error')) },
                        ServerError: { description: 'Internal server error', content: json(schema('Error')) }
                    };
        const restSchemas = {
                        Error: {
                            type: 'object',
                            properties: {
                                success: { type: 'boolean', example: false },
                                message: { type: 'string', example: 'Validation failed' },
                                errors: {
                                    type: 'object',
                                    additionalProperties: { type: 'string' },
                                    example: { date_hired: 'This field is required' }
                                }
                            }
                        },
                        Employee: {
                            type: 'object',
                            properties: {
                                id: { type: 'integer', example: 1 },
                                employee_id: { type: 'string', example: 'EMP-001' },
                                first_name: { type: 'string', example: 'Brandon' },
                                middle_name: nullableString(null),
                                last_name: { type: 'string', example: 'Babatuan' },
                                suffix: nullableString(null),
                                date_of_birth: nullableString('1998-04-15', { format: 'date' }),
                                gender: nullableString('Male', { enum: ['Male', 'Female', 'Other', null] }),
                                phone: nullableString('09171234501'),
                                email: nullableString('brandon@example.com'),
                                address: nullableString('Pulpogan 1, Consolacion, Cebu'),
                                department_id: { type: 'integer', nullable: true, example: 2 },
                                position_id: { type: 'integer', nullable: true, example: 2 },
                                manager_id: { type: 'integer', nullable: true, example: null, description: 'employees.id of the manager this person reports to' },
                                department_name: nullableString('Information Technology'),
                                position_title: nullableString('Software Developer'),
                                date_hired: { type: 'string', format: 'date', example: '2024-01-15' },
                                employment_type: { type: 'string', enum: ['Full-time', 'Part-time', 'Contract', 'Intern'] },
                                employment_status: { type: 'string', enum: ['Active', 'Inactive', 'On Leave', 'Suspended'] }
                            }
                        },
                        EmployeeCreate: {
                            type: 'object',
                            required: ['first_name', 'last_name', 'date_hired'],
                            additionalProperties: false,
                            properties: {
                                first_name: { type: 'string', maxLength: 100 },
                                middle_name: { type: 'string', maxLength: 100, nullable: true },
                                last_name: { type: 'string', maxLength: 100 },
                                suffix: { type: 'string', maxLength: 20, nullable: true },
                                date_of_birth: { type: 'string', format: 'date', nullable: true },
                                gender: { type: 'string', enum: ['Male', 'Female', 'Other'], nullable: true },
                                phone: { type: 'string', maxLength: 30, nullable: true, description: 'At least 7 digits; spaces, ( ) . - and a leading + allowed' },
                                email: { type: 'string', format: 'email', maxLength: 150, nullable: true, description: 'Must be unique (it can be used to sign in)' },
                                address: { type: 'string', maxLength: 1000, nullable: true },
                                department_id: { type: 'integer', minimum: 1, nullable: true },
                                position_id: { type: 'integer', minimum: 1, nullable: true },
                                manager_id: { type: 'integer', minimum: 1, nullable: true, description: 'Must be an employee with an active manager account' },
                                date_hired: { type: 'string', format: 'date' },
                                employment_type: { type: 'string', enum: ['Full-time', 'Part-time', 'Contract', 'Intern'], default: 'Full-time' },
                                employment_status: { type: 'string', enum: ['Active', 'Inactive', 'On Leave', 'Suspended'], default: 'Active' }
                            }
                        },
                        EmployeeUpdate: {
                            type: 'object',
                            minProperties: 1,
                            additionalProperties: false,
                            description: 'Any subset of the fields. first_name, last_name, date_hired, employee_id, employment_type and employment_status cannot be cleared.',
                            properties: {
                                employee_id: { type: 'string', maxLength: 20, example: 'EMP-010', description: 'Must be unique' },
                                first_name: { type: 'string', maxLength: 100 },
                                middle_name: { type: 'string', maxLength: 100, nullable: true },
                                last_name: { type: 'string', maxLength: 100 },
                                suffix: { type: 'string', maxLength: 20, nullable: true },
                                date_of_birth: { type: 'string', format: 'date', nullable: true },
                                gender: { type: 'string', enum: ['Male', 'Female', 'Other'], nullable: true },
                                phone: { type: 'string', maxLength: 30, nullable: true },
                                email: { type: 'string', format: 'email', maxLength: 150, nullable: true },
                                address: { type: 'string', maxLength: 1000, nullable: true },
                                department_id: { type: 'integer', minimum: 1, nullable: true },
                                position_id: { type: 'integer', minimum: 1, nullable: true },
                                manager_id: { type: 'integer', minimum: 1, nullable: true, description: 'Must be an employee with an active manager account, and not the employee themselves' },
                                date_hired: { type: 'string', format: 'date' },
                                employment_type: { type: 'string', enum: ['Full-time', 'Part-time', 'Contract', 'Intern'] },
                                employment_status: { type: 'string', enum: ['Active', 'Inactive', 'On Leave', 'Suspended'] }
                            }
                        },
                        EmployeeStatusChange: {
                            type: 'object',
                            required: ['id', 'status'],
                            additionalProperties: false,
                            properties: {
                                id: { type: 'integer', minimum: 1, description: 'Employee database ID' },
                                status: { type: 'string', enum: ['Inactive', 'Active'] }
                            }
                        },
                        EmployeeStatusResult: {
                            type: 'object',
                            properties: {
                                id: { type: 'integer', example: 3 },
                                employee_id: { type: 'string', example: 'EMP-003' },
                                employment_status: { type: 'string', example: 'Inactive' },
                                login_status: { type: 'string', example: 'Inactive' },
                                login_accounts_updated: { type: 'integer', example: 1, description: '0 when the employee has no login yet' }
                            }
                        },
                        LeaveRequest: {
                            type: 'object',
                            properties: {
                                id: { type: 'integer', example: 1 },
                                employee_id: { type: 'integer', example: 1, description: 'employees.id of the owner' },
                                employee_no: { type: 'string', example: 'EMP-001' },
                                first_name: { type: 'string', example: 'Brandon' },
                                middle_name: nullableString(null),
                                last_name: { type: 'string', example: 'Babatuan' },
                                leave_type_id: { type: 'integer', example: 1 },
                                leave_name: { type: 'string', example: 'Annual Leave' },
                                start_date: { type: 'string', format: 'date', example: '2026-12-01' },
                                end_date: { type: 'string', format: 'date', example: '2026-12-03' },
                                number_of_days: { type: 'number', example: 3 },
                                reason: { type: 'string', example: 'Family vacation' },
                                status: { type: 'string', enum: ['Pending', 'Approved', 'Rejected', 'Cancelled'] },
                                approved_by: { type: 'integer', nullable: true, description: 'users.id of the reviewer' },
                                approved_at: nullableString(null),
                                created_at: { type: 'string', example: '2026-11-06 09:30:00' }
                            }
                        },
                        LeaveReview: {
                            type: 'object',
                            required: ['id', 'action'],
                            additionalProperties: false,
                            properties: {
                                id: { type: 'integer', minimum: 1, description: 'Leave request ID' },
                                action: { type: 'string', enum: ['approve', 'reject'] }
                            }
                        },
                        LeaveFile: {
                            type: 'object',
                            required: ['start_date', 'end_date', 'reason'],
                            additionalProperties: false,
                            description: 'Send exactly one of leave_type_id or other_leave_type.',
                            properties: {
                                leave_type_id: { type: 'integer', minimum: 1 },
                                other_leave_type: { type: 'string', maxLength: 150, description: 'Custom leave type name (registered if new)' },
                                start_date: { type: 'string', format: 'date', description: 'Today or later' },
                                end_date: { type: 'string', format: 'date', description: 'On or after start_date' },
                                reason: { type: 'string', maxLength: 2000 }
                            }
                        },
                        LeaveCancel: {
                            type: 'object',
                            required: ['id'],
                            additionalProperties: false,
                            properties: {
                                id: { type: 'integer', minimum: 1, description: 'Leave request ID' }
                            }
                        },
                        LeaveType: {
                            type: 'object',
                            properties: {
                                id: { type: 'integer', example: 1 },
                                leave_name: { type: 'string', example: 'Annual Leave' },
                                description: nullableString('Paid time off for vacation, rest, and personal recreation'),
                                default_days: { type: 'number', example: 12 }
                            }
                        },
                        Profile: {
                            type: 'object',
                            properties: {
                                id: { type: 'integer', example: 1 },
                                employee_id: { type: 'string', example: 'EMP-001' },
                                first_name: { type: 'string', example: 'Brandon' },
                                middle_name: nullableString(null),
                                last_name: { type: 'string', example: 'Babatuan' },
                                suffix: nullableString(null),
                                full_name: { type: 'string', example: 'Brandon Babatuan' },
                                email: nullableString('brandon@example.com'),
                                phone: nullableString('09171234501'),
                                address: nullableString('Pulpogan 1, Consolacion, Cebu'),
                                gender: nullableString('Male'),
                                date_of_birth: nullableString('1998-04-15'),
                                department_name: nullableString('Information Technology'),
                                position_title: nullableString('Software Developer'),
                                date_hired: { type: 'string', example: '2024-01-15' },
                                employment_type: { type: 'string', example: 'Full-time' },
                                employment_status: { type: 'string', example: 'Active' },
                                avatar_url: { type: 'string', example: 'https://ui-avatars.com/api/?name=Brandon+Babatuan&background=4763ff&color=fff' },
                                account: {
                                    type: 'object',
                                    properties: {
                                        username: { type: 'string', example: 'brandon' },
                                        role: { type: 'string', example: 'employee' },
                                        status: { type: 'string', example: 'Active' }
                                    }
                                },
                                editable_fields: { type: 'array', items: { type: 'string' }, example: ['phone', 'address'] }
                            }
                        },
                        ProfileUpdate: {
                            type: 'object',
                            minProperties: 1,
                            additionalProperties: false,
                            properties: {
                                phone: { type: 'string', maxLength: 30, nullable: true, description: 'At least 7 digits; spaces, ( ) . - and a leading + allowed' },
                                address: { type: 'string', maxLength: 1000, nullable: true }
                            }
                        },
                        PasswordChange: {
                            type: 'object',
                            required: ['current_password', 'new_password', 'confirm_password'],
                            additionalProperties: false,
                            properties: {
                                current_password: { type: 'string', format: 'password' },
                                new_password: { type: 'string', format: 'password', minLength: 8 },
                                confirm_password: { type: 'string', format: 'password', minLength: 8 }
                            }
                        },
                        RealtimeToken: {
                            type: 'object',
                            properties: {
                                enabled: { type: 'boolean', example: true },
                                url: { type: 'string', example: 'ws://localhost:8090/ws' },
                                token: { type: 'string', description: 'base64url(claims).base64url(HMAC-SHA256)' },
                                role: { type: 'string', example: 'employee' },
                                expires_in: { type: 'integer', example: 300 }
                            }
                        },
                        RealtimeError: {
                            type: 'object',
                            properties: {
                                enabled: { type: 'boolean', example: false },
                                error: { type: 'string', example: 'Not logged in' }
                            }
                        }
                    };

        const spec = {
            openapi: '3.0.3',
            info: {
                title: 'Employee HRIS API',
                version: '2.0.0',
                description: [
                        "A complete reference for the Employee HRIS: the JSON REST API **and** every page, form handler, download and live-data endpoint of the web application.",
                        "",
                        "## Signing in",
                        "",
                        "1. Open `/authentication/login.php` in the **same browser** and sign in.",
                        "2. Come back here and press **Try it out** on any endpoint. The `PHPSESSID` cookie is sent automatically.",
                        "",
                        "Browsers follow redirects, so a form post shows the page it redirected to instead of the 302 itself.",
                        "",
                        "## Two kinds of endpoint",
                        "",
                        "| Kind | Where | Behaviour |",
                        "|---|---|---|",
                        "| **REST API** (`JSON` badge) | `/api/*.php` | JSON in, JSON out, real HTTP status codes. Errors look like `{ \"success\": false, \"message\": \"...\" }`. Use these from scripts. |",
                        "| **Web endpoints** | everything else | The application pages. Reading returns **HTML**; saving uses form posts (`application/x-www-form-urlencoded` or multipart) and answers with a **302 redirect** or the same page with a message. Some return JSON or CSV (marked on each operation). |",
                        "",
                        "> **Good to know:** on web endpoints, bad input is often status `200` with an error message, not `4xx`.",
                        "",
                        "One URL can do several jobs. A field such as `form`, `action`, `att_action` or `onb_action` selects which, so those operations show a request body with a choice of variants. Pick one in the **Examples** drop-down.",
                        "",
                        "## Roles, ranks and permissions",
                        "",
                        "- **Account roles:** `admin`, `hr` and `employee`.",
                        "- **Ranks** are stored on the employee record (`rank = employee | team_leader | manager`). Manager and team leader are ranks, **not** roles.",
                        "- What each role or rank may do is a permission matrix (module x action x scope), editable in *Admin > System Settings* (`/admin/permissions.php`).",
                        "- A legacy `manager` **role** is still understood by a few older pages, but accounts cannot be created with it.",
                        "",
                        "## Reading the badges",
                        "",
                        "Every web operation starts with three facts taken from the code: **Who** may use it, how it is **authenticated**, and whether a **CSRF** token is required. The badge next to each endpoint name sums up the authentication:",
                        "",
                        "| Badge | What it means |",
                        "|---|---|",
                        "| **Verified** | `require_access` re-checks the account **in the database on every request**. This is the safest option: a deactivated or re-roled account is signed out. |",
                        "| **Session role** | Only the role saved in the **session** is compared. A deactivated user keeps access until the session ends. |",
                        "| **Any login** | Any signed-in session. No role check and no database re-check. |",
                        "| **No login** | **No check at all.** Anyone who can reach the server can call it. |",
                        "| **JSON** | A REST endpoint under `/api/`. It uses a same-origin check instead of a CSRF token. |",
                        "| **No CSRF** | A form handler that saves data but has no CSRF token. The `admin/*` pages enforce the `csrf` token; most `hr/*` and `employee/*` handlers do not. |",
                        "",
                        "The same facts are also stored in a machine-readable `x-access` extension on each operation.",
                        "",
                        "## Read this first",
                        "",
                        "> **Findings from the audit that produced this document.** See the **Legacy & broken** group for details and one-line fixes.",
                        ">",
                        "> - Three pages have **no login check**: `/hr/onboarding.php`, `/hr/onboarding_documents.php` and `/employee/leave_balance.php`.",
                        "> - `/test_email.php` is public and sends mail on every request.",
                        "> - Three files sit in folders where they cannot load: `hr/api`, `employee/api` and `authentication/generate-setup-link.php`.",
                        "> - Several leftover files should be deleted."
                    ].join('\n')
            },
            servers: [{ url: window.location.origin, description: 'This site' }],
            tags: [
{ name: T.legacy, description: '**Read first.** Endpoints that are broken, unfinished, dead or unsafe. Most have a one-line fix described in the operation. Items flagged **NO LOGIN CHECK** elsewhere in this document (`/hr/onboarding.php`, `/hr/onboarding_documents.php`, `/employee/leave_balance.php`) are documented under their normal group so you see them in context.' },
                { name: T.restEmp, description: 'JSON API for employee records. Needs the `employee_records` permission. **About `manager` in these docs:** some operations below mention a `manager` role with team scope. This layer decides by the account **role** only and never looks at the rank. Accounts cannot currently be created with role `manager`, so an employee who is a manager *by rank* is an `employee` account here and gets `employee` (own-records) behaviour.' },
                { name: T.restLeave, description: 'JSON API for reviewing leave requests (HR and admin). **About `manager` in these docs:** some operations below mention a `manager` role with team scope. This layer decides by the account **role** only and never looks at the rank. Accounts cannot currently be created with role `manager`, so an employee who is a manager *by rank* is an `employee` account here and gets `employee` (own-records) behaviour.' },
                { name: T.restMe, description: 'JSON API for the signed-in employee own profile, photo and password.' },
                { name: T.restMyLv, description: 'JSON API for the signed-in employee own leave requests.' },
                { name: T.restShared, description: 'Lookups and tokens used by several screens.' },
                { name: T.auth, description: 'Sign-in, sign-out, password reset and first-time setup. These pages use their own `csrf_token`.' },
                { name: T.pub, description: 'Reachable without signing in: the careers page, profile photos and this documentation.' },
                { name: T.admUsers, description: 'Administrator screens: accounts, invitations, permission matrix and dashboard.' },
                { name: T.admAudit, description: 'The audit trail of sign-ins and changes, with CSV export.' },
                { name: T.admBackup, description: 'Database backups: run, verify, test-restore, restore, download and schedule. Super-admin only.' },
                { name: T.hrEmp, description: 'Employee directory, hiring form, profile, departments and positions.' },
                { name: T.hrLeave, description: 'Leave types, balances and approvals (HR side).' },
                { name: T.hrAtt, description: 'Attendance records, daily view, anomaly and late/absence reports, work schedules. Most of these only check the session role.' },
                { name: T.hrOt, description: 'Review of overtime requests and the payroll summary export.' },
                { name: T.hrPay, description: 'Salaries, payroll periods, payslips, benefits and final settlements. **Money moves here, and none of these form handlers has a CSRF token.**' },
                { name: T.hrRec, description: 'Job vacancies, candidates, interviews and new-hire onboarding. Contains the pages with **no login check**.' },
                { name: T.hrRep, description: 'HR dashboard, headcount report and promotion approvals.' },
                { name: T.empAtt, description: 'Clock in/out, break and overtime for the signed-in employee.' },
                { name: T.empLeave, description: 'Filing, viewing and cancelling leave.' },
                { name: T.empMe, description: 'Dashboard, profile, settings, payslips and onboarding checklist.' },
                { name: T.empTeam, description: 'Pages only for employees whose rank is `team_leader` or `manager`: team list, team leave approval, promotion recommendations.' },
                { name: T.mgr, description: 'Four older pages that need the legacy account role `manager`. Current managers use the Employee portal pages instead.' },
                { name: T.rt, description: 'The Node.js WebSocket server (default port 8090): live events to browsers, signed publishing from PHP, health and metrics.' },
                { name: T.mon, description: 'The Prometheus exporter (port 9091, localhost only).' }
            ]
,
            security: [{ sessionCookie: [] }],
            paths: Object.assign({}, restPaths, authPaths, adminPaths, hrPaths, empPaths, mgrPaths, rtPaths, monPaths),
            components: {
                securitySchemes: {
                    sessionCookie: {
                        type: 'apiKey',
                        in: 'cookie',
                        name: 'PHPSESSID',
                        description: 'Set automatically when you sign in at /authentication/login.php in this browser.'
                    }
                },
                responses: Object.assign({}, restResponses, {
                    MethodNotAllowed: { description: 'Method not allowed (the `Allow` header lists the accepted methods)', headers: { Allow: { schema: { type: 'string', example: 'GET, POST' } } }, content: json(schema('Error')) },
                    TooManyRequests: { description: 'Rate limit reached', content: json(schema('Error')) },
                    Unavailable: { description: 'A dependency (database, realtime server) is not available', content: json(schema('Error')) }
                }),
                schemas: restSchemas
            }
        };

        // Give every operation a unique operationId (the REST ones already have one).
        (function () {
            const seen = new Set();
            Object.keys(spec.paths).forEach(function (path) {
                Object.keys(spec.paths[path]).forEach(function (m) {
                    const o = spec.paths[path][m];
                    if (!o || typeof o !== 'object' || ['get', 'post', 'put', 'patch', 'delete'].indexOf(m) < 0) return;
                    if (o.operationId) { seen.add(o.operationId); return; }
                    let id = m + path.replace(/\.php$/, '').replace(/[^a-zA-Z0-9]+/g, '_').replace(/_+$/, '');
                    let n = id, i = 2;
                    while (seen.has(n)) n = id + '_' + (i++);
                    o.operationId = n; seen.add(n);
                });
            });
        })();

        SwaggerUIBundle({
            dom_id: '#swagger-ui',
            spec: spec,
            withCredentials: true,
            deepLinking: true,
            displayRequestDuration: true,
            docExpansion: 'none',
            filter: false,                  // replaced by the search box in the sidebar
            persistAuthorization: true,
            defaultModelsExpandDepth: 0,
            showExtensions: false,          // the access facts are shown as badges instead
            showCommonExtensions: true,
            requestSnippetsEnabled: true,   // copy-ready curl command after "Execute"
            syntaxHighlight: { activated: true, theme: 'monokai' }
        });

        // =====================================================================
        // Docs UI: sidebar, search, badges, theme. Presentation only: nothing
        // here changes the API description above.
        // =====================================================================
        (function initDocsUi() {
            const METHODS = ['get', 'post', 'put', 'patch', 'delete'];
            const $ = (sel) => document.querySelector(sel);
            const el = (tag, cls, text) => {
                const n = document.createElement(tag);
                if (cls) n.className = cls;
                if (text != null) n.textContent = text;
                return n;
            };

            // ---- A flat list of every endpoint, built from the spec ----------
            const ENDPOINTS = [];
            Object.keys(spec.paths).forEach(function (path) {
                METHODS.forEach(function (m) {
                    const o = spec.paths[path][m];
                    if (!o) return;
                    ENDPOINTS.push({
                        method: m,
                        path: path,
                        summary: o.summary || '',
                        tag: (o.tags || [''])[0],
                        id: o.operationId,
                        access: o['x-access'] || null
                    });
                });
            });
            const BY_ID = {};
            ENDPOINTS.forEach(function (e) { BY_ID[e.id] = e; });

            // ---- Hero numbers -------------------------------------------------
            $('#st-version').textContent = spec.info.version;
            $('#st-total').textContent = ENDPOINTS.length;
            $('#st-rest').textContent = ENDPOINTS.filter(function (e) { return e.path.indexOf('/api/') === 0; }).length;
            $('#st-groups').textContent = spec.tags.length;

            // ---- Theme and mobile drawer --------------------------------------
            function setTheme(t) {
                document.documentElement.setAttribute('data-theme', t);
                try { localStorage.setItem('hris-docs-theme', t); } catch (e) { /* storage blocked */ }
                $('#theme-ico').textContent = t === 'dark' ? '☀' : '☾';
            }
            setTheme(document.documentElement.getAttribute('data-theme') || 'dark');
            $('#theme').addEventListener('click', function () {
                setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
            });
            const closeNav = function () { document.body.classList.remove('nav-open'); };
            $('#nav-toggle').addEventListener('click', function () { document.body.classList.toggle('nav-open'); });

            // ---- Jumping to a group or an endpoint ----------------------------
            function findTagEl(tag) {
                return Array.prototype.find.call(document.querySelectorAll('.opblock-tag'), function (h) {
                    return h.getAttribute('data-tag') === tag;
                });
            }
            function scrollToEl(node) { node.scrollIntoView({ behavior: 'smooth', block: 'start' }); }

            function goTo(tag, opId) {
                const h = findTagEl(tag);
                if (!h) return;
                if (h.getAttribute('data-is-open') !== 'true') h.click();
                if (!opId) { scrollToEl(h); return; }
                let tries = 0;
                (function wait() {
                    // The endpoint is only drawn once its group is open, so poll briefly.
                    const op = document.querySelector('.opblock[id$="-' + opId + '"]');
                    if (op) {
                        if (!op.classList.contains('is-open')) {
                            const c = op.querySelector('.opblock-summary-control');
                            if (c) c.click();
                        }
                        scrollToEl(op);
                        op.classList.add('flash');
                        setTimeout(function () { op.classList.remove('flash'); }, 1800);
                        return;
                    }
                    if (++tries < 40) setTimeout(wait, 50);
                })();
            }

            // ---- Sidebar: groups ----------------------------------------------
            function groupOf(name) {
                if (name === T.legacy) return 'Start here';
                if (name.indexOf('REST') === 0) return 'REST API';
                if (name === T.auth || name === T.pub) return 'Sign-in & public';
                if (name.indexOf('Admin') === 0) return 'Admin';
                if (name.indexOf('HR') === 0) return 'HR';
                if (name.indexOf('Employee portal') === 0) return 'Employee portal';
                if (name === T.mgr) return 'Manager portal';
                return 'Infrastructure';
            }
            function shortName(name) {
                const i = name.indexOf(' \u00b7 ');
                return i < 0 ? name : name.slice(i + 3);
            }

            (function buildNav() {
                const nav = $('#sb-nav');
                const counts = {};
                ENDPOINTS.forEach(function (e) { counts[e.tag] = (counts[e.tag] || 0) + 1; });
                let last = null;
                spec.tags.forEach(function (t) {
                    const g = groupOf(t.name);
                    if (g !== last) { nav.appendChild(el('div', 'sb-group', g)); last = g; }
                    const b = el('button', 'sb-item' + (t.name === T.legacy ? ' warn' : ''));
                    b.type = 'button';
                    b.appendChild(el('span', null, shortName(t.name)));
                    b.appendChild(el('span', 'n', counts[t.name] || 0));
                    b.addEventListener('click', function () { goTo(t.name); closeNav(); });
                    nav.appendChild(b);
                });
            })();

            // ---- Sidebar: search ----------------------------------------------
            (function buildSearch() {
                const input = $('#sb-q'), res = $('#sb-res'), nav = $('#sb-nav');
                const LIMIT = 40;

                function run() {
                    const q = input.value.trim().toLowerCase();
                    if (!q) { res.hidden = true; nav.hidden = false; return; }
                    const terms = q.split(/\s+/);
                    const hits = ENDPOINTS.filter(function (e) {
                        const hay = (e.method + ' ' + e.path + ' ' + e.summary + ' ' + e.tag).toLowerCase();
                        return terms.every(function (t) { return hay.indexOf(t) >= 0; });
                    });
                    res.textContent = '';
                    nav.hidden = true;
                    res.hidden = false;
                    res.appendChild(el('div', 'sb-group', hits.length + (hits.length === 1 ? ' match' : ' matches')));
                    if (!hits.length) res.appendChild(el('div', 'sb-empty', 'Nothing found. Try a shorter word, for example "leave" or "payslip".'));
                    hits.slice(0, LIMIT).forEach(function (e) {
                        const b = el('button', 'sb-hit');
                        b.type = 'button';
                        b.appendChild(el('span', 'mp mp-' + e.method, e.method));
                        b.appendChild(el('span', 'p', e.path));
                        if (e.summary) b.appendChild(el('span', 's', e.summary));
                        b.addEventListener('click', function () { goTo(e.tag, e.id); closeNav(); });
                        res.appendChild(b);
                    });
                    if (hits.length > LIMIT) res.appendChild(el('div', 'sb-empty', 'Showing the first ' + LIMIT + '. Add another word to narrow it down.'));
                }

                input.addEventListener('input', run);
                input.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter') { const first = res.querySelector('.sb-hit'); if (first) first.click(); }
                    if (ev.key === 'Escape') { input.value = ''; run(); input.blur(); }
                });
                document.addEventListener('keydown', function (ev) {
                    const a = document.activeElement;
                    const typing = a && (/^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) || a.isContentEditable);
                    if (ev.key === '/' && !typing && !ev.ctrlKey && !ev.metaKey) { ev.preventDefault(); document.body.classList.add('nav-open'); input.focus(); }
                });
                $('#focus-search').addEventListener('click', function () { document.body.classList.add('nav-open'); input.focus(); });
            })();

            // ---- Toolbar: method filter, collapse all, "read first" -----------
            (function buildToolbar() {
                const bar = $('#methods');
                METHODS.forEach(function (m) {
                    const c = el('button', 'chip m-' + m);
                    c.type = 'button';
                    c.appendChild(el('i'));
                    c.appendChild(document.createTextNode(m.toUpperCase()));
                    c.title = 'Show or hide ' + m.toUpperCase() + ' endpoints';
                    c.addEventListener('click', function () {
                        document.body.classList.toggle('hide-' + m, c.classList.toggle('off'));
                    });
                    bar.appendChild(c);
                    bar.appendChild(document.createTextNode(' '));
                });
                $('#collapse-all').addEventListener('click', function () {
                    document.querySelectorAll('.opblock-tag[data-is-open="true"]').forEach(function (h) { h.click(); });
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                });
                $('#goto-legacy').addEventListener('click', function () { goTo(T.legacy); });
            })();

            // ---- Access badges next to each endpoint name ---------------------
            const BADGES = {
                guard: ['acc-ok', 'Verified', 'The account is re-checked in the database on every request'],
                role: ['acc-warn', 'Session role', 'Only the role saved in the session is checked'],
                user: ['acc-warn', 'Any login', 'Any signed-in session; no role check'],
                none: ['acc-bad', 'No login', 'No authentication at all'],
                json: ['acc-info', 'JSON', 'JSON REST endpoint under /api/']
            };
            function badgesFor(e) {
                const list = [];
                if (e.access) {
                    list.push(BADGES[e.access.authentication]);
                    if (e.method !== 'get' && e.access.csrf === 'none') {
                        list.push(['acc-bad acc-outline', 'No CSRF', 'This form handler has no CSRF token']);
                    }
                } else if (e.path.indexOf('/api/') === 0) {
                    list.push(BADGES.json);
                }
                return list.filter(Boolean);
            }
            function decorate() {
                document.querySelectorAll('#swagger-ui .opblock:not([data-acc])').forEach(function (node) {
                    node.setAttribute('data-acc', '1');
                    const e = BY_ID[(node.id || '').split('-').pop()];
                    const host = node.querySelector('.opblock-summary-description');
                    if (!e || !host) return;
                    badgesFor(e).forEach(function (b) {
                        const s = el('span', 'acc ' + b[0], b[1]);
                        s.title = b[2];
                        host.appendChild(s);
                    });
                });
            }
            // Endpoints are drawn when a group opens, so badge them as they appear.
            let queued = false;
            new MutationObserver(function () {
                if (queued) return;
                queued = true;
                requestAnimationFrame(function () { queued = false; decorate(); });
            }).observe($('#swagger-ui'), { childList: true, subtree: true });
            decorate();
        })();
    </script>
</body>

</html>
