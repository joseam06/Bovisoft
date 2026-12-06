<style>
    /* Keep the original link markup and its red/left-to-right underline. */
    #mainNav { padding: 0; border-bottom-color: #b91c1c24; box-shadow: 0 4px 20px #0000000a; }
    #mainNav.navbar-scrolled { padding: 0; }
    #mainNav > div { display: grid; grid-template-columns: minmax(0,1fr) auto minmax(0,1fr); gap: 24px; min-height: 84px; align-items: center; }
    #mainNav > div > div { justify-self: start; min-width: 0; }
    #mainNav > div > [data-open] { justify-self: end; white-space: nowrap; }
    #mainNav #public-nav { display: flex; align-items: center; gap: 28px; padding: 4px 24px; border: 1px solid #b91c1c1a; border-radius: 12px; background: #fff; }
    #mainNav #public-nav a { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 0; font-size: .9rem; white-space: nowrap; }
    #mainNav #public-nav a:focus-visible { outline: 2px solid #b91c1c; outline-offset: 4px; border-radius: 3px; }
    #mainNav #public-nav-toggle { border: 1px solid #b91c1c24; background: #fff; width: 44px; height: 44px; }
    @media (max-width: 1023px), (hover: none) and (pointer: coarse) {
        #mainNav > div { grid-template-columns: minmax(0,1fr) auto auto; padding: 12px 20px; gap: 12px; min-height: 80px; }
        #mainNav > div > [data-open] { width: auto; order: 2; grid-column: 2; grid-row: 1; }
        #mainNav #public-nav-toggle { order: 3; grid-column: 3; grid-row: 1; }
        #mainNav #public-nav { display: none; grid-column: 1 / -1; grid-row: 2; gap: 4px 24px; padding: 8px 16px; width: 100%; }
        #mainNav #public-nav[data-open="true"] { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); }
        #mainNav #public-nav a { justify-self: center; }
    }
    @media (max-width: 479px) {
        #mainNav > div { grid-template-columns: minmax(0,1fr) auto; padding: 12px 16px; }
        #mainNav #public-nav-toggle { grid-column: 2; }
        #mainNav > div > [data-open] { grid-column: 1 / -1; grid-row: 2; width: 100%; }
        #mainNav #public-nav { grid-row: 3; }
        #mainNav #public-nav[data-open="true"] { grid-template-columns: repeat(2,minmax(0,1fr)); }
    }
    #landing-surface { background: linear-gradient(90deg,#b91c1c 0%,#700606 28%,#180000 65%,#000 90%); }
    #landing-page { --ink: #ffffff; --muted: #dedede; --red: #b91c1c; color: var(--ink); }
    #landing-page *, #landing-footer * { box-sizing: border-box; }
    #landing-page ::selection { background: #f7c7ca; color: #451017; }
    #landing-page section { scroll-margin-top: 100px; }
    #landing-page .lp-wrap, #landing-footer .lp-wrap { width: min(1240px, calc(100% - 48px)); margin-inline: auto; }
    #landing-page h1, #landing-page h2, #landing-page h3 { font-weight: 750; letter-spacing: -.03em; }
    #landing-page h1 { font-size: clamp(2.65rem, 5vw, 4.65rem); line-height: 1.08; max-width: 12ch; margin: 0 0 24px; }
    #landing-page h2 { font-size: clamp(2rem, 3.5vw, 3.1rem); line-height: 1.15; max-width: 23ch; margin-bottom: 20px; }
    #landing-page p { line-height: 1.75; }
    #landing-page .lp-section { padding: 64px 0; }
    #landing-page .lp-lead { font-size: 1.1rem; color: var(--muted); max-width: 58ch; }
    #landing-page .lp-actions { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; margin-top: 30px; }
    #landing-page .lp-button { position: relative; isolation: isolate; overflow: hidden; min-height: 48px; padding: 13px 22px; display: inline-flex; align-items: center; justify-content: center; gap: 10px; border-radius: 10px; font-weight: 700; font-size: .95rem; background: var(--red); color: #fff; text-decoration: none; transition: background .3s,transform .3s cubic-bezier(.16,1,.3,1),box-shadow .3s; }
    #landing-page .lp-button::before { content: ''; position: absolute; inset: 0; pointer-events: none; z-index: -1; background: linear-gradient(110deg,transparent 20%,#fff9 48%,transparent 76%); transform: translateX(-140%) skewX(-15deg); }
    #landing-page .lp-button:is(:hover,:focus-visible) { background: #85151c; transform: translateY(-3px); box-shadow: 0 8px 24px #0006,0 0 0 1px #ffb0a0,0 0 24px #ff605d80; font-weight: 800; }
    #landing-page .lp-button:is(:hover,:focus-visible)::before { animation: bovi-button-shine .8s ease-out 1; }
    #landing-page .lp-button:active { transform: translateY(0) scale(.98); box-shadow: 0 2px 12px #0005,0 0 14px #ff605d60; }
    @keyframes bovi-button-shine { to { transform: translateX(140%) skewX(-15deg); } }
    #mainNav [data-open] { position: relative; isolation: isolate; overflow: hidden; transition: transform .3s cubic-bezier(.16,1,.3,1),box-shadow .3s; }
    #mainNav [data-open]::before { content: ''; position: absolute; inset: 0; pointer-events: none; z-index: -1; background: linear-gradient(110deg,transparent 20%,#fff7 48%,transparent 76%); transform: translateX(-140%) skewX(-15deg); }
    #mainNav [data-open]:is(:hover,:focus-visible) { font-weight: 800; transform: translateY(-2px); box-shadow: 0 6px 18px #7f1d1d40,0 0 18px #ef444466; }
    #mainNav [data-open]:is(:hover,:focus-visible)::before { animation: bovi-button-shine .8s ease-out 1; }
    #mainNav [data-open]:focus-visible { outline: 3px solid #b91c1c; outline-offset: 4px; }
    #mainNav [data-open]:active { transform: translateY(0) scale(.98); }
    #landing-page .lp-link { position: relative; color: inherit; font-weight: 700; display: inline-flex; gap: 12px; align-items: center; min-height: 48px; text-underline-offset: 5px; transition: color .25s,text-shadow .25s; }
    #landing-page .lp-link::after, #landing-page a.lp-contact-method .lp-contact-value::after { content: ''; position: absolute; bottom: 3px; left: 0; width: 100%; height: 2px; background: currentColor; transform: scaleX(0); transform-origin: left center; transition: transform .3s ease; pointer-events: none; }
    #landing-page .lp-link:is(:hover,:focus-visible) { color: #fff; font-weight: 750; text-shadow: 0 0 14px #ff8070; }
    #landing-page .lp-link:is(:hover,:focus-visible)::after, #landing-page a.lp-contact-method:is(:hover,:focus-visible) .lp-contact-value::after { transform: scaleX(1); }
    #landing-page :where(a,button,summary):focus-visible, #landing-footer a:focus-visible { outline: 3px solid #e38738; outline-offset: 5px; }
    #landing-page .lp-hero { color: #fff; padding: 140px 0 44px; overflow: hidden; }
    #landing-page .lp-hero-grid { display: grid; grid-template-columns: 1fr 1.15fr; gap: 52px; align-items: center; }
    #landing-page .lp-hero .lp-lead { color: #f5dbd6; max-width: 45ch; }
    #landing-page .lp-hero h1 em { font-style: normal; color: #fff; }
    #landing-page .lp-hero .lp-button { background: #fff9f4; color: #77151d; }
    #landing-page .lp-hero .lp-button:hover { background: #f7e8dc; }
    #landing-page .lp-screen { margin: 0; min-width: 0; }
    #landing-page .lp-screen img { width: 100%; height: auto; border-radius: 12px; box-shadow: 0 20px 50px #24050945; display: block; }
    #landing-page .lp-screen figcaption { margin-top: 15px; font-size: .8rem; line-height: 1.6; color: #f1d1cd; }
    #landing-page .lp-livestock { position: relative; isolation: isolate; margin: 10px; }
    #landing-page .lp-livestock::before { content: ''; position: absolute; inset: -14px; background: radial-gradient(ellipse at center,#ff5149b3 0%,#ef252573 40%,#e51e1e1a 65%,transparent 78%); border-radius: 38px; transform: none; filter: blur(22px); opacity: 0; transition: opacity .65s ease,transform .7s cubic-bezier(.16,1,.3,1); z-index: -1; pointer-events: none; }
    #landing-page .lp-livestock img { aspect-ratio: auto; object-fit: contain; border-radius: 24px; transform: none; transition: transform .7s cubic-bezier(.16,1,.3,1),box-shadow .7s ease; box-shadow: 0 24px 55px #0008; }
    #landing-page .lp-livestock::after { content: ''; position: absolute; inset: 0; border-radius: 24px; pointer-events: none; transform: none; opacity: 0; box-shadow: 0 0 10px 2px #ff8c8073,0 0 25px 8px #ff464680,0 0 52px 14px #e525254d; filter: blur(5px); transition: transform .7s cubic-bezier(.16,1,.3,1),opacity .65s ease; z-index: -1; }
    #landing-page .lp-livestock:hover img { transform: translateY(-10px) rotate(-3deg) scale(1.025); box-shadow: 0 24px 45px #0006; }
    #landing-page .lp-livestock:hover::before, #landing-page .lp-livestock:hover::after { opacity: 1; transform: translateY(-10px) rotate(-3deg) scale(1.025); }
    #landing-page .lp-product-preview { max-width: 860px; margin: 24px auto 30px; }
    #landing-page .lp-promises { display: flex; flex-wrap: wrap; gap: 20px 42px; margin-top: 36px; padding-top: 22px; border-top: 1px solid #ffffff38; font-size: .875rem; color: #f8e6df; }
    #landing-page .lp-promises i { color: #ffc49b; margin-right: 9px; }
    #landing-page .lp-intro { display: grid; grid-template-columns: 1fr 1fr; gap: 36px; align-items: center; margin-bottom: 30px; }
    #landing-page .lp-intro h2 { margin: 0; }
    #landing-page .lp-benefit-list { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 28px; }
    #landing-page .lp-benefit-list article { padding-top: 25px; border-top: 1px solid #ffffff38; }
    #landing-page .lp-benefit-list i { color: #ffc49b; font-size: 1.4rem; margin-bottom: 22px; }
    #landing-page h3 { font-size: 1.2rem; line-height: 1.4; margin-bottom: 12px; }
    #landing-page .lp-benefit-list p, #landing-page .lp-module p { color: var(--muted); font-size: .95rem; }
    #landing-page .lp-modules { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); column-gap: 44px; margin-top: 28px; }
    #landing-page .lp-module { display: flex; gap: 20px; padding: 27px 0; border-top: 1px solid #ffffff38; }
    #landing-page .lp-module > i { flex: 0 0 24px; color: #ffc49b; font-size: 1.3rem; margin-top: 5px; }
    #landing-page .lp-module h3 { margin-bottom: 5px; }
    #landing-page .lp-offline-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 48px; align-items: start; }
    #landing-page .lp-offline-intro > i { font-size: 2rem; color: #ffc49b; margin-bottom: 25px; }
    #landing-page .lp-steps { list-style: none; padding: 0; counter-reset: steps; }
    #landing-page .lp-steps li { position: relative; padding: 0 0 20px 46px; counter-increment: steps; }
    #landing-page .lp-steps li::before { content: counter(steps); position: absolute; left: 0; top: 0; width: 31px; height: 31px; border: 1px solid #ffffff60; border-radius: 50%; display: grid; place-items: center; color: #ffc49b; font-weight: 650; }
    #landing-page .lp-steps p { color: #e7d4d2; font-size: .95rem; }
    #landing-page .lp-note { font-size: .85rem; color: #e7d4d2; padding-top: 20px; border-top: 1px solid #ffffff38; }
    #landing-page .lp-faq { max-width: 860px; }
    #landing-page .lp-faq h2 { margin-bottom: 24px; }
    #landing-page details { border-bottom: 1px solid #ffffff38; }
    #landing-page summary { padding: 22px 36px 22px 0; cursor: pointer; font-weight: 650; position: relative; list-style: none; line-height: 1.5; }
    #landing-page summary::-webkit-details-marker { display: none; }
    #landing-page summary::after { content: '+'; position: absolute; right: 3px; top: 17px; font-size: 1.65rem; color: #ffc49b; }
    #landing-page details[open] summary::after { content: '−'; }
    #landing-page details > p { padding: 0 35px 24px 0; color: var(--muted); }
    #landing-page .lp-contact { color: #fff; padding-top: 44px; }
    #landing-page .lp-contact-grid { display: grid; grid-template-columns: 1.2fr 1fr; gap: 64px; align-items: center; padding-top: 40px; border-top: 1px solid #ffffff38; }
    #landing-page .lp-contact .lp-lead { color: #f5dbd6; }
    #landing-page .lp-contact .lp-button { background: #fff9f4; color: #77151d; }
    #landing-page .lp-contact-methods { font-style: normal; min-width: 0; }
    #landing-page .lp-contact-method { display: grid; grid-template-columns: 24px minmax(0,1fr) 16px; gap: 16px; align-items: center; padding: 20px 0; border-bottom: 1px solid #ffffff30; color: #fff; }
    #landing-page .lp-contact-method > i:first-child { color: #ff8a80; font-size: 1.15rem; }
    #landing-page .lp-contact-method > i:last-child:not(:first-child) { transform: rotate(45deg); font-size: .8rem; transition: transform .25s; }
    #landing-page a.lp-contact-method .lp-contact-value { position: relative; display: inline-block; padding-bottom: 6px; font-weight: 700; }
    #landing-page a.lp-contact-method:hover > i:last-child { transform: translate(2px,-2px) rotate(45deg); }
    #landing-page .lp-contact-label { display: block; font-size: .8rem; color: #dedede; margin-bottom: 5px; }
    #landing-page .lp-contact-value { display: block; font-size: clamp(.95rem,1.5vw,1.15rem); font-weight: 600; overflow-wrap: anywhere; }
    #landing-page .lp-contact-location { border-bottom: 0; }
    #landing-footer { color: #dedede; padding: 0 0 24px; font-size: .875rem; }
    #landing-footer .lp-footer-top { padding: 24px 0; border-top: 1px solid #ffffff38; text-align: center; }
    #landing-footer .lp-footer-logo { position: relative; display: inline-flex; align-items: center; color: #fff; font-weight: 750; font-size: 1.6rem; min-height: 44px; transform: translateX(8px); }
    #landing-footer .lp-footer-brand { display: flex; flex-direction: column; align-items: center; text-align: center; }
    #landing-footer .lp-footer-logo img { position: absolute; right: calc(100% + 4px); top: 50%; transform: translateY(-50%); width: 44px; height: 44px; max-width: none; object-fit: contain; }
    #landing-footer .lp-footer-brand p { line-height: 1.6; margin-top: 10px; }
    #landing-footer a:focus-visible { outline: 2px solid #ff8a80; outline-offset: 4px; border-radius: 3px; }
    #landing-footer .lp-footer-bottom { border-top: 1px solid #ffffff24; padding-top: 20px; font-size: .8rem; text-align: center; }
    @media (max-width: 767px) { #landing-page .lp-contact-grid { padding-top: 28px; } }
    #landing-page .lp-hero-grid > *, #landing-page .lp-intro > *, #landing-page .lp-offline-grid > *, #landing-page .lp-contact-grid > * { min-width: 0; }
    @media (max-width: 1023px) {
        #landing-page .lp-hero { padding-top: 40px; }
        #landing-page .lp-hero-grid { gap: 30px; }
        #landing-page h1 { font-size: clamp(2.4rem,5.4vw,4rem); }
        #landing-page .lp-offline-grid { gap: 40px; }
    }
    @media (max-width: 767px) {
        #landing-page .lp-wrap, #landing-footer .lp-wrap { width: calc(100% - 40px); }
        #landing-page .lp-hero-grid, #landing-page .lp-intro, #landing-page .lp-benefit-list, #landing-page .lp-modules, #landing-page .lp-offline-grid, #landing-page .lp-contact-grid { grid-template-columns: 1fr; gap: 22px; }
        #landing-page .lp-hero { padding-bottom: 36px; }
        #landing-page h1 { font-size: clamp(2.5rem,9vw,3.5rem); max-width: 14ch; }
        #landing-page .lp-section { padding: 40px 0; }
        #landing-page .lp-intro { margin-bottom: 24px; }
        #landing-page .lp-promises { margin-top: 34px; gap: 15px; flex-direction: column; }
        #landing-page .lp-modules { gap: 0; }
        #landing-page .lp-screen { margin-top: 12px; }
    }
    /* A strong red-to-black identity, with quieter structure below the hero. */
    #landing-page .lp-hero-grid { grid-template-columns: 1fr 1.1fr; gap: 64px; }
    #landing-page .lp-hero .lp-lead { color: #ededed; }
    #landing-page .lp-screen figcaption, #landing-page .lp-promises, #landing-page .lp-contact .lp-lead { color: #dedede; }
    #landing-page .lp-promises i, #landing-page .lp-benefit-list i, #landing-page .lp-module > i, #landing-page .lp-offline-intro > i, #landing-page summary::after { color: #ff8a80; }
    #landing-page .lp-steps li::before { color: #fff; border-color: #ffffff65; background: #0003; }
    #landing-page .lp-steps p, #landing-page .lp-note { color: #dedede; }
    #landing-page .lp-product-preview { padding: 8px; background: #ffffff0d; border: 1px solid #ffffff24; border-radius: 18px; }
    #landing-page .lp-product-preview figcaption { padding: 2px 12px 8px; }
    #landing-page .lp-module { padding: 22px 0; }
    #landing-page .lp-module h3 { font-size: 1.3rem; }
    #landing-page .lp-benefit-list article { padding-top: 22px; }
    #landing-page .lp-contact .lp-button { background: #fff; color: #991b1b; }
    @media (max-width: 1023px) { #landing-page .lp-hero-grid { gap: 36px; } }
    @media (max-width: 767px) { #landing-page .lp-hero-grid { grid-template-columns: 1fr; gap: 32px; } #landing-page .lp-livestock { margin: 12px 6px; } }
    @media (prefers-reduced-motion: reduce) { #landing-page .lp-button, #landing-page .lp-link, #landing-page .lp-livestock img, #landing-page .lp-livestock::before, #landing-page .lp-livestock::after { transition: none; animation: none; } #landing-page .lp-button:is(:hover,:focus-visible,:active) { transform: none; } #landing-page .lp-button::before, #landing-page .lp-button:is(:hover,:focus-visible)::before { animation: none; display: none; } #landing-page .lp-livestock:hover img, #landing-page .lp-livestock:hover::before, #landing-page .lp-livestock:hover::after { transform: rotate(-3deg); animation: none; } }
    @media (prefers-reduced-motion: reduce) { #mainNav [data-open] { transition: none; } #mainNav [data-open]:is(:hover,:focus-visible,:active) { transform: none; } #mainNav [data-open]::before, #mainNav [data-open]:is(:hover,:focus-visible)::before { animation: none; display: none; } }
    @media (prefers-reduced-motion: reduce) { #landing-page .lp-contact-method > i:last-child { transition: none; } #landing-page a.lp-contact-method:hover > i:last-child { transform: rotate(45deg); } }
    @media (prefers-reduced-motion: reduce) { #landing-page .lp-link::after, #landing-page a.lp-contact-method .lp-contact-value::after { transition-duration: .15s; } }
</style>
