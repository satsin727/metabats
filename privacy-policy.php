<?php
// BATs legal information page.
// Update these values before publishing.
$companyName = "TekTrekkers [INSERT FULL REGISTERED LEGAL NAME]";
$contactEmail = "[INSERT OFFICIAL SUPPORT / PRIVACY EMAIL]";
$governingJurisdiction = "[INSERT APPLICABLE JURISDICTION]";
$effectiveDate = "December 17, 2026";
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="index,follow">
  <title>Privacy Policy | BATs</title>
  <meta name="description" content="Privacy Policy for the BATs application by TekTrekkers.">
  <style>
:root {
  --brand: #2457a6;
  --brand-dark: #173b73;
  --ink: #1f2937;
  --muted: #64748b;
  --line: #e5eaf1;
  --surface: #ffffff;
  --page: #f4f7fb;
}
* { box-sizing: border-box; }
body {
  margin: 0; background: var(--page); color: var(--ink);
  font: 15px/1.7 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
}
.site-header { background: #fff; border-bottom: 1px solid var(--line); }
.header-inner, .container, .footer-inner {
  width: min(100% - 36px, 980px); margin: 0 auto;
}
.header-inner { min-height: 76px; display:flex; align-items:center; justify-content:space-between; gap:20px; }
.brand { color:var(--brand-dark); font-size:21px; font-weight:750; letter-spacing:-.4px; text-decoration:none; }
.brand small { display:block; color:var(--muted); font-size:11px; font-weight:500; letter-spacing:1.2px; text-transform:uppercase; }
nav { display:flex; gap:20px; flex-wrap:wrap; }
nav a { color:#475569; text-decoration:none; font-size:13px; font-weight:600; }
nav a:hover, nav a.active { color:var(--brand); }
.container { padding:48px 0 64px; }
.eyebrow { color:var(--brand); text-transform:uppercase; font-size:11px; font-weight:750; letter-spacing:1.5px; }
h1 { margin:8px 0 8px; color:#14243b; font-size:clamp(30px, 5vw, 42px); line-height:1.15; letter-spacing:-1.1px; }
.intro { color:var(--muted); margin:0; }
.meta { display:flex; flex-wrap:wrap; gap:8px 22px; color:var(--muted); font-size:13px; margin-top:22px; }
.content { background:var(--surface); border:1px solid var(--line); border-radius:14px; padding:clamp(22px, 5vw, 42px); margin-top:30px; box-shadow:0 8px 28px rgba(25,55,95,.045); }
h2 { color:#182b45; font-size:19px; margin:30px 0 8px; line-height:1.35; }
h2:first-child { margin-top:0; }
p { margin:8px 0 14px; }
ul { padding-left:22px; margin:8px 0 18px; }
li { padding-left:4px; margin:5px 0; }
a { color:var(--brand); }
.scope { background:#f2f6fc; border:1px solid #dce7f6; border-radius:9px; padding:14px 16px; overflow-wrap:anywhere; }
.site-footer { border-top:1px solid var(--line); background:#fff; color:var(--muted); font-size:12px; }
.footer-inner { padding:22px 0; display:flex; justify-content:space-between; flex-wrap:wrap; gap:10px 20px; }
@media(max-width:600px) {
 .header-inner { align-items:flex-start; flex-direction:column; padding:16px 0; gap:12px; }
 nav { gap:14px; }
 .container { padding-top:32px; }
 .content { border-radius:10px; }
}
</style>
</head>
<body>
<header class="site-header">
  <div class="header-inner">
    <a class="brand" href="/appxbats/">BATs <small>Metahorizon Bench ATS</small></a>
    <nav aria-label="Legal navigation">
      <a href="/appxbats/">Home</a>
      <a class="active" href="/appxbats/privacy-policy.php">Privacy Policy</a>
      <a class="" href="/appxbats/terms.php">Terms of Service</a>
    </nav>
  </div>
</header>
<main class="container">
  <div class="eyebrow">BATs · Legal</div>
  <h1>Privacy Policy</h1>
  <p class="intro">Information about the use of the BATs application and its Gmail integration.</p>
  <div class="meta"><span><strong>Effective date:</strong> <?= htmlspecialchars($effectiveDate, ENT_QUOTES, 'UTF-8') ?></span><span><strong>Operated by:</strong> <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?></span></div>
  <article class="content">

<h2>1. Introduction</h2>
<p><?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?> ("we", "our", or "us") operates BATs ("Application"). This Privacy Policy explains how information is handled when you connect a Google account to BATs to send emails.</p>
<p>By using BATs and authorizing Google account access, you acknowledge this Privacy Policy.</p>

<h2>2. Google Account Information and Permission</h2>
<p>BATs uses Google's OAuth 2.0 authorization process. The application requests the following Gmail API scope:</p>
<div class="scope"><strong>Gmail send permission</strong><br><code>https://www.googleapis.com/auth/gmail.send</code></div>
<p>This permission allows BATs to send email messages on your behalf from the Google account you authorize. BATs does not request Gmail permission to read your inbox.</p>
<p>To perform the send-email function, BATs may process recipient addresses, message subject and body, attachments you select, and OAuth credentials or tokens needed to maintain the authorization you granted.</p>

<h2>3. How We Use Google User Data</h2>
<p>We use information obtained through Google APIs only to provide the email-sending feature you request, maintain the authorized connection, protect the service, and troubleshoot operational issues.</p>
<ul>
<li>Send emails that you submit through BATs.</li>
<li>Transmit recipient addresses, subject lines, message content, and selected attachments to Gmail for delivery.</li>
<li>Maintain the OAuth authorization where the application is configured to support continued access.</li>
<li>Diagnose errors, prevent abuse, and protect the application.</li>
</ul>
<p><strong>BATs does not use the Gmail API to read, search, or retrieve inbox messages, or to modify or delete mailbox messages or settings.</strong></p>

<h2>4. Google API Services User Data Policy and Limited Use</h2>
<p>BATs' use and transfer of information received from Google APIs will comply with the Google API Services User Data Policy, including its Limited Use requirements.</p>
<p>We do not sell Google user data, use it for targeted advertising, or use it to train generalized artificial intelligence or machine-learning models. We do not transfer Google user data except as necessary to provide or improve user-facing features, comply with applicable law, protect against security threats or abuse, or as otherwise permitted by the Google API Services User Data Policy.</p>
<p>Human access to Google user data is limited to circumstances permitted by Google's policies, such as with user consent, for security purposes, to comply with applicable law, or to provide support where necessary.</p>

<h2>5. Storage and Security</h2>
<p>We use reasonable technical and organizational safeguards designed to protect information against unauthorized access, loss, misuse, alteration, or disclosure. Access to application data is restricted to authorized personnel and systems that need it to operate or support BATs.</p>
<p>OAuth tokens, including refresh tokens if retained, are used only to maintain the authorization granted by you and provide the email-sending functionality. Before publishing this policy, the operator must ensure that its actual token storage, encryption, access controls, and logging practices match this description.</p>

<h2>6. Sharing and Service Providers</h2>
<p>We do not sell or rent personal information or Google user data. Information may be processed by Google to authenticate your account and send email, and by hosting, infrastructure, security, or support providers to the extent necessary to operate BATs. Such providers should be contractually or otherwise appropriately restricted to handling information for the services they provide.</p>
<p>We may also disclose information where required by law or where reasonably necessary to protect users, the public, or the security of BATs.</p>

<h2>7. Retention and Deletion</h2>
<p>We retain information only for as long as needed for the purposes described in this policy, including service operation, security, legal compliance, and dispute resolution. When it is no longer needed, we delete it or securely dispose of it, subject to applicable legal requirements and legitimate backup cycles.</p>
<p>Users may request deletion of personal information by contacting us at the address below. Before publishing, the operator should add its actual deletion response timeframe and backup-retention period and ensure these practices are followed.</p>

<h2>8. Revoking Google Access</h2>
<p>You can revoke BATs' access to your Google Account at any time through <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener noreferrer">Google Account permissions</a>. After access is revoked, BATs cannot continue sending email using that authorization. You may also contact us to request deletion of associated information.</p>

<h2>9. Children's Privacy</h2>
<p>BATs is not directed to children under 13, and we do not knowingly collect personal information from children under 13.</p>

<h2>10. Changes to This Policy</h2>
<p>We may update this Privacy Policy from time to time. The updated version will be posted on this page with a revised effective date. Your continued use of BATs after an update takes effect is subject to the updated policy, to the extent permitted by law.</p>

<h2>11. Contact Us</h2>
<p>For privacy questions or requests relating to your information, contact:</p>
<p><strong><?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?></strong><br>
Website: <a href="https://bats.tektrekkers.com/appxbats/">https://bats.tektrekkers.com/appxbats/</a><br>
Email: <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?></a></p>

  </article>
</main>
<footer class="site-footer">
  <div class="footer-inner">
    <span>© <?= date('Y') ?> <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?>. All rights reserved.</span>
    <span><a href="/appxbats/privacy-policy.php">Privacy</a> · <a href="/appxbats/terms.php">Terms</a> · <a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>">Contact</a></span>
  </div>
</footer>
</body>
</html>
