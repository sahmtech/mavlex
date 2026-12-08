<style>
    body.login-screen {
        display: block;
        min-height: 100vh;
        margin: 0;
        background: #f3f0f6 !important;
        background-image: none !important;
        overflow-x: hidden;
        overflow-y: auto;
    }
    body.login-screen::before,
    body.login-screen .auth-header {
        display: none !important;
    }
    body.login-screen .container-fluid {
        width: 100%;
        min-height: 100vh;
        padding: 0 !important;
        margin: 0;
    }
    body.login-screen h1,
    body.login-screen h2 {
        color: inherit;
    }

    .login-shell {
        min-height: 100vh;
        display: grid;
        grid-template-columns: minmax(0, 1.15fr) minmax(300px, 0.85fr);
    }
    .login-form-side {
        display: flex;
        flex-direction: column;
        min-height: 100vh;
        padding: 28px 7vw 40px;
        background: #f3f0f6;
    }
    .login-toolbar {
        display: flex;
        justify-content: flex-start;
        align-items: center;
        min-height: 36px;
    }
    .login-toolbar summary {
        color: #3d3450 !important;
        background: #fff;
        border: 1px solid #e6e0ee;
        border-radius: 999px;
        padding: 6px 14px;
    }
    .login-card {
        width: min(420px, 100%);
        margin: auto;
    }
    .login-logo {
        height: 46px;
        width: auto;
        margin-bottom: 22px;
        display: block;
    }
    .login-card h1 {
        margin: 0 0 6px;
        font-size: 32px;
        font-weight: 800;
        color: #1b1428 !important;
        line-height: 1.25;
    }
    .login-card h1 + form {
        margin-top: 22px;
    }
    .login-lead {
        margin: 0 0 28px;
        color: #6d657c;
        font-size: 15px;
    }
    .login-alert {
        border: 0;
        border-radius: 12px;
        margin-bottom: 18px;
    }
    .login-field {
        margin-bottom: 16px;
    }
    .login-field label {
        display: block;
        margin-bottom: 8px;
        color: #3c334c !important;
        font-size: 13px;
        font-weight: 700;
    }
    body.login-screen .login-card .form-control {
        width: 100%;
        height: 52px !important;
        border-radius: 14px !important;
        border: 1px solid #e3dcec !important;
        background: #fff !important;
        color: #1b1428 !important;
        box-shadow: none !important;
        padding: 0 16px;
        font-size: 15px;
        font-weight: 600 !important;
    }
    body.login-screen .login-card .form-control:focus {
        border-color: #3a2460 !important;
        box-shadow: 0 0 0 4px rgba(58, 36, 96, 0.12) !important;
    }
    .login-password {
        position: relative;
    }
    .login-password .form-control {
        padding-inline-end: 48px;
    }
    .login-reveal {
        position: absolute;
        inset-inline-end: 8px;
        top: 50%;
        transform: translateY(-50%);
        width: 36px;
        height: 36px;
        display: grid;
        place-items: center;
        border: 0;
        background: transparent;
        color: #675d78;
        cursor: pointer;
        padding: 0;
        z-index: 2;
    }
    .login-reveal svg {
        width: 22px;
        height: 22px;
    }
    .login-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        margin: 2px 0 18px;
    }
    .login-remember {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0;
        color: #3c334c !important;
        font-weight: 600;
        font-size: 14px;
        cursor: pointer;
    }
    .login-remember input {
        width: 16px;
        height: 16px;
        accent-color: #3a2460;
        margin: 0;
    }
    .login-forgot,
    a.login-back,
    button.login-back {
        color: #5b3d86;
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
        background: transparent;
        border: 0;
        padding: 0;
        cursor: pointer;
    }
    .login-forgot:hover,
    a.login-back:hover,
    button.login-back:hover {
        color: #3a2460;
        text-decoration: underline;
    }
    .login-back-wrap {
        margin-top: 18px;
        text-align: center;
    }
    .login-error {
        display: block;
        margin-top: 6px;
        color: #9b2c2c;
        font-size: 13px;
        font-weight: 600;
    }
    .login-submit {
        width: 100%;
        height: 52px;
        border: 0;
        border-radius: 14px;
        background: #3a2460;
        color: #fff;
        font-size: 16px;
        font-weight: 800;
        cursor: pointer;
        transition: background 0.2s ease, transform 0.2s ease;
    }
    .login-submit:hover {
        background: #4c3178;
    }
    .login-submit:active {
        transform: translateY(1px);
    }
    .login-register {
        margin-top: 22px;
        text-align: center;
        color: #6d657c;
        font-size: 14px;
    }
    .login-register a {
        color: #3a2460;
        font-weight: 800;
        text-decoration: none;
    }
    .login-register a:hover {
        text-decoration: underline;
    }
    .login-demo {
        margin-bottom: 22px;
        padding: 14px;
        border-radius: 16px;
        background: #fff;
        border: 1px solid #e6e0ee;
        max-height: 180px;
        overflow: auto;
    }
    .login-demo h4 {
        margin: 0 0 10px;
        font-size: 14px;
        color: #1b1428;
    }
    .login-demo-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }
    .login-demo a {
        display: block;
        text-align: center;
        padding: 6px 8px;
        border-radius: 10px;
        background: #f3f0f6;
        color: #3a2460;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
    }

    .login-panel {
        position: relative;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        justify-content: flex-end;
        align-items: flex-start;
        padding: 64px;
        color: #fff;
        background:
            radial-gradient(circle at 18% 18%, rgba(226, 196, 150, 0.38), transparent 28%),
            radial-gradient(circle at 82% 72%, rgba(143, 92, 196, 0.45), transparent 36%),
            linear-gradient(165deg, #4a2d72 0%, #241433 48%, #140e1e 100%);
    }
    .login-panel::before {
        content: "";
        position: absolute;
        width: 420px;
        height: 420px;
        border: 1px solid rgba(255, 255, 255, 0.16);
        border-radius: 50%;
        top: -90px;
        inset-inline-start: -80px;
    }
    .login-panel::after {
        content: "";
        position: absolute;
        inset: 0;
        background-image: radial-gradient(rgba(255, 255, 255, 0.18) 1px, transparent 1px);
        background-size: 22px 22px;
        opacity: 0.28;
        pointer-events: none;
    }
    .login-panel-name {
        position: relative;
        z-index: 1;
        margin: 0;
        font-size: clamp(42px, 4.6vw, 68px);
        font-weight: 800;
        line-height: 1.15;
        letter-spacing: 0;
    }
    .login-panel-rule {
        position: relative;
        z-index: 1;
        width: 54px;
        height: 3px;
        margin-bottom: 18px;
        border-radius: 99px;
        background: #e4c79a;
    }

    @media (max-width: 900px) {
        .login-shell {
            grid-template-columns: 1fr;
        }
        .login-panel {
            min-height: 168px;
            align-items: flex-end;
            padding: 28px 24px;
        }
        .login-form-side {
            min-height: auto;
            padding: 22px 20px 48px;
        }
        .login-card h1 {
            font-size: 28px;
        }
    }
</style>
