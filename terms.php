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
  <title>Terms of Service | BATs</title>
  <meta name="description" content="Terms of Service for the BATs application by TekTrekkers.">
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
      <a class="" href="/appxbats/privacy-policy.php">Privacy Policy</a>
      <a class="active" href="/appxbats/terms.php">Terms of Service</a>
    </nav>
  </div>
</header>
<main class="container">
  <div class="eyebrow">BATs · Legal</div>
  <h1>Terms of Service</h1>
  <p class="intro">Information about the use of the BATs application and its Gmail integration.</p>
  <div class="meta"><span><strong>Effective date:</strong> <?= htmlspecialchars($effectiveDate, ENT_QUOTES, 'UTF-8') ?></span><span><strong>Operated by:</strong> <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?></span></div>
  <article class="content">

<h2>1. Acceptance of Terms</h2>
<p>These Terms of Service ("Terms") govern your access to and use of BATs. By accessing or using the application, you agree to these Terms. If you do not agree, do not use BATs.</p>

<h2>2. Description of the Service</h2>
<p>BATs is an application operated by <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?> that provides email-sending functionality through Google's Gmail API. Users can connect a Google account through OAuth 2.0 and submit email recipients, subject lines, message content, and attachments for sending through that account.</p>
<p>The Gmail API scope used for this feature is:</p>
<div class="scope"><code>https://www.googleapis.com/auth/gmail.send</code></div>
<p>This scope permits sending email on the user's behalf. BATs does not request Gmail API permission to read inbox messages or manage mailbox settings.</p>

<h2>3. Google Account Authorization</h2>
<p>You must authorize BATs through Google's OAuth consent process to use the Gmail sending feature. You represent that you own the Google account or are authorized to connect and use it. You may revoke access at any time through <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener noreferrer">Google Account permissions</a>. BATs can send email only while valid authorization and the required permissions remain available.</p>
<p>Your use of Google services is also subject to Google's applicable terms, policies, and technical limits.</p>

<h2>4. Your Responsibilities</h2>
<p>You are responsible for:</p>
<ul>
<li>Ensuring that recipient addresses and message content are accurate and lawful.</li>
<li>Obtaining any consent or legal basis required before sending marketing or other messages.</li>
<li>Complying with applicable anti-spam, privacy, data-protection, and electronic-communications laws.</li>
<li>Keeping your Google account and access to BATs secure.</li>
<li>Ensuring you have the rights and permissions needed for any content or attachments you send.</li>
</ul>
<p>You are responsible for the messages sent through your authorized account.</p>

<h2>5. Acceptable Use</h2>
<p>You must not use BATs to send unlawful, fraudulent, deceptive, abusive, threatening, or harmful communications; distribute malware or phishing content; impersonate another person without authorization; infringe intellectual-property or privacy rights; send spam or unsolicited bulk email in violation of applicable law or Google's policies; or circumvent Google's API limits, security controls, or restrictions.</p>
<p>We may suspend or restrict access where we reasonably believe the service is being misused or these Terms have been violated.</p>

<h2>6. Google Services, Limits, and Email Delivery</h2>
<p>BATs depends on Google Gmail API services. Availability and delivery may be affected by Google's API availability, account-specific sending limits, security checks, recipient address validity, network conditions, or third-party outages. We do not guarantee uninterrupted service, successful delivery, or that a recipient's mail system will accept or display a message.</p>

<h2>7. Privacy</h2>
<p>Your use of BATs is also governed by our <a href="/appxbats/privacy-policy.php">Privacy Policy</a>, which explains how information is handled. Our use and transfer of information received from Google APIs is subject to the Google API Services User Data Policy, including its Limited Use requirements.</p>

<h2>8. Intellectual Property and User Content</h2>
<p>BATs, including its software, design, and branding, is owned by <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?> or its licensors. Subject to these Terms, we grant you a limited, non-exclusive, non-transferable right to use the application for its intended purpose. You retain responsibility for the content you submit and must have the rights necessary to send it.</p>

<h2>9. Suspension and Termination</h2>
<p>You may stop using BATs and revoke its Google authorization at any time. We may suspend or terminate access if we reasonably believe you have violated these Terms, created a security risk, used the service unlawfully, or if continued operation is restricted by Google or applicable law.</p>

<h2>10. Disclaimer</h2>
<p>To the extent permitted by law, BATs is provided on an "as is" and "as available" basis without warranties that the service will be uninterrupted, error-free, or compatible with every account configuration. We are not responsible for restrictions imposed by Google, third-party outages, or email delivery failures outside our reasonable control.</p>

<h2>11. Limitation of Liability</h2>
<p>To the maximum extent permitted by applicable law, <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?> will not be liable for indirect, incidental, special, exemplary, or consequential damages arising from use of BATs, including loss of data, business interruption, or email delivery failures. Nothing in these Terms limits liability that cannot legally be limited.</p>

<h2>12. Changes to These Terms</h2>
<p>We may update these Terms from time to time. Updated Terms will be posted on this page with a revised effective date. Continued use after the updated Terms take effect constitutes acceptance to the extent permitted by law.</p>

<h2>13. Governing Law</h2>
<p>These Terms are governed by the laws of <?= htmlspecialchars($governingJurisdiction, ENT_QUOTES, 'UTF-8') ?>, without regard to conflict-of-law principles, subject to any mandatory legal protections that apply.</p>

<h2>14. Contact</h2>
<p>For questions about these Terms, contact:</p>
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
