        .paper { max-width:66rem; margin:8px auto; overflow-wrap:anywhere }
        #article-support {
            margin:0 0 0 auto; width:min(30rem,100%); max-width:100%;
            height:100dvh; max-height:100dvh; overflow-y:auto; overscroll-behavior:contain
        }
        #article-support::backdrop { background:rgba(0,0,0,.45) }
        @media screen and (min-width:1200px) {
            .paper:has(> #article-support[open]) {
                display:grid; grid-template-columns:minmax(0,2fr) minmax(21rem,1fr);
                max-width:none; align-items:start; row-gap:1rem; grid-template-rows:auto 1fr
            }
            .paper:has(> #article-support[open]) > article {
                grid-column:1; grid-row:span 2; width:auto; padding-right:1.5rem
            }
            .paper:has(> #article-support[open]) > aside { grid-column:2; width:auto }
            .paper:has(> #article-support[open]) > .alert { grid-column:1 / -1 }
            #article-support[open] {
                position:static; grid-column:2; width:auto; height:auto; max-height:none; margin:0;
                min-width:0; justify-self:stretch
            }
            .row > #article-support[open] { margin-inline:calc(.5 * var(--bs-gutter-x)) }
        }
        .prose { line-height:1.7; overflow-x:auto }
        .prose p { line-height:1.5 }
        .prose p:has(+ p) { margin-bottom:.375rem }
        .prose p:empty:not(:last-child) { min-height:1lh }
        .prose li { line-height:1.5 }
        .prose li > p:is(:last-child, :has(+ ul, + ol)) { margin-bottom:0 }
        .prose :is(h1,h2,h3,h4,h5,h6) {
            margin:1.2em 0 .5em; line-height:1.3; font-weight:650; color:var(--bs-emphasis-color)
        }
        .prose h1 { font-size:clamp(1.5rem,1.25rem + .5vw,1.75rem); letter-spacing:-.02em }
        .prose h1:first-child { margin:0 0 1.25rem }
        .prose h2 { font-size:1.3125rem }
        .prose h3 { font-size:1.125rem }
        .prose h4 { font-size:1rem }
        .prose h5 { font-size:.9375rem }
        .prose h6 { font-size:.875rem }
        .prose table { width:100%; margin-bottom:1.5rem }
        .prose table[data-width="auto"] { width:auto }
        .prose th { font-weight:inherit }
        .prose :is(th,td) { border:1px solid var(--bs-border-color); padding:.375rem; vertical-align:top }
        .prose :is(th,td) p:last-child { margin-bottom:0 }
        .prose img {
            max-width:100%; height:auto; border-radius:var(--bs-border-radius);
            outline:1px solid var(--bs-border-color); outline-offset:-1px
        }
        .prose blockquote { border-left:3px solid var(--bs-info); padding-left:1rem }
        .prose pre {
            background:var(--bs-tertiary-bg); color:var(--bs-body-color); border:1px solid var(--bs-border-color);
            border-radius:var(--bs-border-radius-lg); padding:.85rem 1rem; line-height:1.55; tab-size:4; overflow-x:auto
        }
        .prose pre code { color:inherit; font-size:inherit; white-space:pre; overflow-wrap:normal; word-break:normal }
        .prose li > pre { margin-block:.4rem }
        @supports selector(li:has(> pre:first-child)) {
            .prose li:has(> pre:first-child) { list-style-type:none }
            .prose li > pre:first-child {
                display:flex; align-items:baseline; gap:.75rem; margin-inline-start:-2rem
            }
            .prose li > pre:first-child::before {
                content:"•"; flex:none; min-width:2ch; text-align:end; color:var(--bs-secondary-color); user-select:none
            }
            .prose ol > li > pre:first-child::before { content:counter(list-item) "." }
            .prose li > pre:first-child > code { flex:1; min-width:0; overflow-x:auto }
        }
        .prose :not(pre) > code {
            padding:.1em .3em; border-radius:.25rem; background:var(--bs-tertiary-bg); color:var(--bs-code-color)
        }
        .prose span[data-color] { color:var(--article-color) }
        @supports (color:oklch(from red l c h)) {
            .prose span[data-color] { color:oklch(from var(--article-color) min(l,.57) c h) }
            @media screen {
                [data-bs-theme="dark"] .prose span[data-color] { color:oklch(from var(--article-color) max(l,.72) c h) }
            }
        }
        @media print {
            body {
                color-scheme:light; color:#111; background:white;
                --bs-body-color:#111; --bs-emphasis-color:#000; --bs-secondary-color:#444;
                --bs-tertiary-bg:#f5f5f5; --bs-border-color:#bbb; --bs-code-color:#84204e
            }
            .prose, .prose pre, .prose pre code, .prose .tableWrapper { overflow:visible !important }
            .prose pre, .prose pre code { white-space:pre-wrap; overflow-wrap:anywhere }
            .prose a { color:#0645ad }
            .prose :is(h1,h2,h3,h4,h5,h6) { break-after:avoid }
            .prose :is(img,tr,pre) { break-inside:avoid }
            footer.alert {
                break-inside:avoid; --bs-alert-color:#111; --bs-alert-bg:transparent;
                --bs-alert-border-color:#bbb
            }
        }
