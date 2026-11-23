<style>
    * { box-sizing: border-box; }
    body {
        margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 28px 16px;
        font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #25324b;
        background:
            radial-gradient(760px 480px at 8% -8%, rgba(125, 190, 255, .30), transparent 62%),
            radial-gradient(700px 460px at 104% 4%, rgba(165, 145, 255, .24), transparent 58%),
            radial-gradient(700px 480px at 52% 112%, rgba(90, 200, 180, .22), transparent 62%),
            #f5f7fb;
    }
    .card {
        width: min(94vw, 440px); background: rgba(255, 255, 255, .92); border: 1px solid #e8edf5; border-radius: 28px;
        padding: 36px 34px 32px; box-shadow: 0 2px 4px rgba(37, 50, 75, .04), 0 24px 60px rgba(37, 50, 75, .10);
        backdrop-filter: blur(8px);
    }
    .brand { display: flex; align-items: center; gap: 12px; margin-bottom: 26px; }
    .brand .mark {
        width: 44px; height: 44px; border-radius: 15px; display: grid; place-items: center; color: #fff;
        background: linear-gradient(135deg, #27b0a4, #5f8cf2); box-shadow: 0 10px 24px rgba(60, 150, 200, .30);
    }
    .brand b { display: block; font-size: .72rem; letter-spacing: .12em; text-transform: uppercase; color: #1a9f93; font-weight: 650; }
    .brand span { display: block; font-size: .95rem; color: #7b8aa0; margin-top: 2px; }
    h1 { margin: 0 0 6px; font-size: 1.6rem; font-weight: 650; letter-spacing: -.02em; }
    p { margin: 0 0 20px; color: #7b8aa0; font-size: .92rem; line-height: 1.55; }
    label { display: block; font-size: .72rem; margin: 16px 0 7px; font-weight: 650; letter-spacing: .06em; text-transform: uppercase; color: #7b8aa0; }
    input[type="email"], input[type="password"], input[type="text"] {
        width: 100%; height: 46px; border: 1px solid #dbe3ee; border-radius: 14px; padding: 0 15px; font-size: .95rem;
        background: #fbfcfe; color: #25324b; transition: border-color .18s ease, box-shadow .18s ease, background .18s ease;
    }
    input:focus { outline: none; border-color: #8fd3cc; background: #fff; box-shadow: 0 0 0 4px rgba(26, 159, 147, .14); }
    input[type="checkbox"] { accent-color: #1a9f93; width: 16px; height: 16px; }
    .row { margin-top: 16px; display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    .row label { margin: 0; text-transform: none; letter-spacing: 0; font-size: .88rem; font-weight: 500; color: #47556e; display: flex; gap: 8px; align-items: center; }
    button {
        width: 100%; height: 48px; margin-top: 22px; border: 0; border-radius: 14px; color: #fff; font-size: .95rem; font-weight: 600; cursor: pointer;
        background: linear-gradient(135deg, #27b0a4, #1a9f93); box-shadow: 0 8px 22px rgba(26, 159, 147, .30);
        transition: transform .18s ease, box-shadow .2s ease;
    }
    button:hover { transform: translateY(-1px); box-shadow: 0 12px 28px rgba(26, 159, 147, .36); }
    a { color: #3b5fd0; text-decoration: none; font-size: .88rem; font-weight: 500; }
    a:hover { text-decoration: underline; }
    .links { margin-top: 20px; text-align: center; }
    .error { margin-bottom: 14px; border: 1px solid #f7ccd4; background: #fff0f2; color: #8f2a3f; padding: 11px 14px; border-radius: 14px; font-size: .88rem; line-height: 1.5; }
</style>
