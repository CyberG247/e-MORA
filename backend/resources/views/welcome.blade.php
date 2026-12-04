<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>E-Mora — Election Monitoring, Observation, Reporting &amp; Analysis</title>
    <style>
        :root {
            --green: #008751;
            --forest: #005A36;
            --white: #FFFFFF;
            --neutral: #F6F9F7;
            --dark: #0B1510;
            --gold: #B4821E;
            --crimson: #DC2626;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--neutral);
            color: var(--dark);
            line-height: 1.6;
        }
        .disclaimer {
            background: var(--forest);
            color: var(--white);
            padding: 10px 20px;
            text-align: center;
            font-size: 13px;
            font-weight: 600;
            border-bottom: 3px solid var(--green);
        }
        .header {
            background: var(--white);
            border-bottom: 1px solid #d7e3dc;
            padding: 18px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .shield {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: var(--green);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 18px;
        }
        .hero {
            background: linear-gradient(135deg, #005A36 0%, #008751 60%, #0B1510 100%);
            color: var(--white);
            padding: 56px 32px;
        }
        .container { max-width: 1120px; margin: 0 auto; }
        .hero h1 { font-size: 36px; font-weight: 800; margin-bottom: 10px; }
        .hero p.tagline { color: #d1fae5; font-size: 18px; font-weight: 600; margin-bottom: 16px; }
        .hero p.desc { max-width: 760px; color: #ecfdf5; margin-bottom: 28px; }
        .actions { display: flex; gap: 14px; flex-wrap: wrap; }
        .btn-primary {
            background: var(--white);
            color: var(--forest);
            padding: 12px 24px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 700;
            display: inline-block;
        }
        .btn-secondary {
            border: 1.5px solid var(--white);
            color: var(--white);
            padding: 11px 22px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            display: inline-block;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            padding: 40px 32px;
        }
        .card {
            background: var(--white);
            border: 1px solid #dce7e0;
            border-top: 4px solid var(--green);
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 6px rgba(11, 21, 16, 0.04);
        }
        .card h3 { color: var(--forest); margin-bottom: 8px; font-size: 17px; }
        .card p { font-size: 14px; color: #334139; }
        .footer {
            background: var(--dark);
            color: #d1fae5;
            padding: 24px 32px;
            font-size: 13px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="disclaimer">
        E-Mora — Internal Party Observation System &bull; Non-Official Data (Not Affiliated with INEC)
    </div>

    <header class="header">
        <div class="brand">
            <div class="shield">EM</div>
            <div>
                <div style="font-size:20px;font-weight:800;color:#005A36;">E-Mora</div>
                <div style="font-size:12px;color:#475569;">Election Monitoring, Observation, Reporting &amp; Analysis</div>
            </div>
        </div>
        <div style="font-size:13px;font-weight:600;color:#008751;">
            SecureNet Infrastructure Consult Limited
        </div>
    </header>

    <section class="hero">
        <div class="container">
            <h1>E-Mora Control Room Platform</h1>
            <p class="tagline">Situational Awareness. Responsible Reporting. Secure Operations.</p>
            <p class="desc">
                Enterprise internal election monitoring, geo-scoped observer deployment, incident escalation,
                SHA-256 evidence custody, non-official result document review, and GIS situational mapping
                for authorised party operations across Nigerian states.
            </p>
            <div class="actions">
                <a href="/admin/login" class="btn-primary">Open Control Room (/admin)</a>
                <a href="/emergency" class="btn-secondary" style="background:#DC2626;border-color:#DC2626;color:#FFFFFF;font-weight:800;">Polling Agent Emergency SOS (/emergency)</a>
                <a href="/forum" class="btn-secondary" style="background:#005A36;border-color:#FFFFFF;color:#FFFFFF;font-weight:700;">Agents Group Chat Forum (/forum)</a>
                <a href="/api/v1/health" class="btn-secondary">API Health Status</a>
            </div>
        </div>
    </section>

    <main class="container">
        <div class="grid">
            <div class="card">
                <h3>12-Role Geo-Scoped RBAC</h3>
                <p>Strict State, LGA, and Ward isolation across 6 specialised command dashboards with dual-control approvals.</p>
            </div>
            <div class="card">
                <h3>Evidence Chain of Custody</h3>
                <p>Magic-byte validation, malware scanning, SHA-256 checksums, immutable originals, and full access logging.</p>
            </div>
            <div class="card">
                <h3>GIS &amp; Coverage Analytics</h3>
                <p>Leaflet/OpenStreetMap operational clustering with role-tiered coordinate precision redaction and gap alerts.</p>
            </div>
            <div class="card">
                <h3>Tamper-Evident Audit Ledger</h3>
                <p>Append-only SHA-256 hash-chained audit logs verifiable via CLI and Auditor compliance views.</p>
            </div>
        </div>
    </main>

    <footer class="footer">
        &copy; {{ date('Y') }} SecureNet Infrastructure Consult Limited &bull; E-Mora Internal Observation Platform &bull; Non-Official Data Only
    </footer>
</body>
</html>
