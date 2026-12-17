<?php
$companyName = "TekTrekkers Solutions Private Limited";
$contactEmail = "contact@tektrekkers.com";
$governingJurisdiction = "India";
$effectiveDate = "December 17, 2026";
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="index,follow">
<meta name="theme-color" content="#173b73">
<link rel="icon" type="image/png" href="/appxbats/images/tektrekkers_logo.png">
<link rel="apple-touch-icon" href="/appxbats/images/tektrekkers_logo.png">
<title>Privacy Policy | BATs</title>
<meta name="description" content="Privacy Policy for the BATs applicant tracking system by TekTrekkers Solutions Private Limited.">
<style>
:root{--brand:#2457a6;--brand-dark:#173b73;--ink:#1f2937;--muted:#64748b;--line:#e5eaf1;--surface:#fff;--page:#f4f7fb}
*{box-sizing:border-box}body{margin:0;background:var(--page);color:var(--ink);font:15px/1.7 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif}
.site-header{background:#fff;border-bottom:1px solid var(--line)}.header-inner,.container,.footer-inner{width:min(100% - 36px,980px);margin:0 auto}
.header-inner{min-height:76px;display:flex;align-items:center;justify-content:space-between;gap:20px}.brand{color:var(--brand-dark);font-size:21px;font-weight:750;letter-spacing:-.4px;text-decoration:none}.brand small{display:block;color:var(--muted);font-size:11px;font-weight:500;letter-spacing:1.2px;text-transform:uppercase}
nav{display:flex;gap:20px;flex-wrap:wrap}nav a{color:#475569;text-decoration:none;font-size:13px;font-weight:600}nav a:hover,nav a.active{color:var(--brand)}
.container{padding:48px 0 64px}.eyebrow{color:var(--brand);text-transform:uppercase;font-size:11px;font-weight:750;letter-spacing:1.5px}
h1{margin:8px 0;color:#14243b;font-size:clamp(30px,5vw,42px);line-height:1.15;letter-spacing:-1.1px}.intro{color:var(--muted);margin:0}
.meta{display:flex;flex-wrap:wrap;gap:8px 22px;color:var(--muted);font-size:13px;margin-top:22px}
.content{background:var(--surface);border:1px solid var(--line);border-radius:14px;padding:clamp(22px,5vw,42px);margin-top:30px;box-shadow:0 8px 28px rgba(25,55,95,.045)}
h2{color:#182b45;font-size:19px;margin:30px 0 8px;line-height:1.35}h2:first-child{margin-top:0}p{margin:8px 0 14px}ul{padding-left:22px;margin:8px 0 18px}li{padding-left:4px;margin:5px 0}
a{color:var(--brand)}.scope{background:#f2f6fc;border:1px solid #dce7f6;border-radius:9px;padding:14px 16px;overflow-wrap:anywhere}
.site-footer{border-top:1px solid var(--line);background:#fff;color:var(--muted);font-size:12px}.footer-inner{padding:22px 0;display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px 20px}
@media(max-width:600px){.header-inner{align-items:flex-start;flex-direction:column;padding:16px 0;gap:12px}nav{gap:14px}.container{padding-top:32px}.content{border-radius:10px}}
</style>
</head>
<body>
<header class="site-header"><div class="header-inner">
<a class="brand" href="/appxbats/" aria-label="TekTrekkers BATs home"><img src="/appxbats/images/tektrekkers_logo.png" alt="TekTrekkers" style="display:block;max-width:220px;max-height:54px;width:auto;height:auto;object-fit:contain"></a>
<nav aria-label="Legal navigation">
<a href="/appxbats/">Home</a>
<a class="active" href="/appxbats/privacy-policy.php">Privacy Policy</a>
<a class="" href="/appxbats/terms.php">Terms of Service</a>
</nav></div></header>
<main class="container"><div class="eyebrow">BATs · Legal</div>
<h1>Privacy Policy</h1><p class="intro">How BATs handles account connections and email-sending functionality.</p>
<div class="meta"><span><strong>Effective date:</strong> <?= htmlspecialchars($effectiveDate, ENT_QUOTES, 'UTF-8') ?></span>
<span><strong>Operated by:</strong> <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?></span></div>
<article class="content">

<h2>1. About This Policy</h2>
<p>TekTrekkers Solutions Private Limited ("TekTrekkers", "we", "us", or "our") operates BATs, an applicant tracking system ("BATs" or the "Service"). This Privacy Policy explains how we collect, use, disclose, and protect information when an organization or its authorized user connects a Google account to BATs to send recruitment, application, interview, onboarding, and other business-related email updates.</p>
<p>BATs sends messages using the Google account and email address that the user has chosen to connect and authorize. The connected account remains under the user's control.</p>

<h2>2. Gmail Permission Requested</h2>
<p>When a user chooses to connect Gmail, BATs uses Google's OAuth 2.0 authorization flow and requests the Gmail API scope below:</p>
<div class="scope"><strong>Gmail send-only permission</strong><br><code>https://www.googleapis.com/auth/gmail.send</code></div>
<p>This permission allows BATs to send email messages on behalf of the connected Google account. BATs does not request Gmail API permission to read, search, or retrieve inbox messages, or to modify or delete mailbox messages or settings.</p>
<p>A user may decline authorization. If authorization is not granted or is later revoked, Gmail sending features that depend on that connection will not work.</p>

<h2>3. Information We Process</h2>
<p>To provide the email-sending feature, BATs may process:</p>
<ul>
<li>Google account identifier and email address made available during OAuth authorization, where returned by Google or otherwise provided by the user;</li>
<li>OAuth access tokens and, where offline access is enabled, refresh tokens;</li>
<li>recipient email addresses, sender details, subject lines, message body, and attachments selected or generated by the user through BATs;</li>
<li>message delivery responses, timestamps, error details, and limited technical logs needed to operate, secure, and troubleshoot the Service; and</li>
<li>account, organization, and user information entered into BATs in the ordinary course of using the ATS.</li>
</ul>
<p>Users and their organizations are responsible for ensuring that they have an appropriate legal basis and any required notices or permissions to use candidate, client, employee, and recipient information in BATs.</p>

<h2>4. How We Use Information</h2>
<p>We use the information described above to:</p>
<ul>
<li>connect and maintain the Google account authorization requested by the user;</li>
<li>send email updates, notifications, and communications that the user or their organization initiates or configures through BATs;</li>
<li>associate sending activity with the relevant ATS workflow, such as candidate, interview, recruitment, or onboarding updates;</li>
<li>display sending status or errors and provide support;</li>
<li>protect the Service, detect misuse, enforce our terms, and comply with legal obligations.</li>
</ul>
<p>BATs does not use Gmail API data to advertise to users, build advertising profiles, or train generalized artificial intelligence or machine-learning models.</p>

<h2>5. Google API Services User Data Policy — Limited Use</h2>
<p>Our use and transfer of information received from Google APIs will comply with the Google API Services User Data Policy, including its Limited Use requirements. We do not sell Google user data. We do not use Google user data for targeted advertising. We do not transfer Google user data except as necessary to provide or improve user-facing features, comply with applicable law, protect against security threats or abuse, or as otherwise permitted by the Google API Services User Data Policy.</p>
<p>Human access to Google user data is restricted to circumstances permitted by Google's policies, including where the user has provided consent, where necessary for security purposes, to comply with applicable law, or to provide support where necessary.</p>

<h2>6. Storage and Security</h2>
<p>We apply reasonable technical and organizational safeguards designed to protect information against unauthorized access, loss, misuse, alteration, or disclosure. These safeguards are intended to include access controls, role-based access, secure transmission using HTTPS/TLS, and encryption of sensitive credentials at rest where supported by the production environment.</p>
<p>OAuth tokens are treated as confidential credentials, are accessible only to systems and personnel who need them to operate or support the authorized email-sending feature, and must not be exposed in application pages, URLs, client-side code, or routine logs. We do not ask users to provide their Google passwords to BATs.</p>
<p><strong>Operational requirement:</strong> The Service operator must configure and maintain encryption at rest for stored OAuth tokens and appropriate key management before enabling production Gmail connections. This policy must be kept aligned with the controls actually deployed.</p>

<h2>7. Retention and Deletion</h2>
<p>We retain OAuth authorization credentials only while the user or organization maintains the connected account and the connection is needed to provide the requested email-sending feature. When a user disconnects Gmail, revokes access, or requests deletion, we will disable the connection and delete or render unusable the associated OAuth tokens within 30 days, except where retention is required by law or necessary to address security incidents.</p>
<p>Email message content and attachments are processed to submit the message to Gmail. BATs should not retain full message content or attachments longer than needed to complete the sending operation unless the user-facing ATS feature clearly requires a record and the organization has configured that feature. Basic delivery metadata and technical logs may be retained for up to 90 days for audit, troubleshooting, and security, after which they are deleted or de-identified unless a longer period is legally required.</p>
<p>Users may submit deletion requests to contact@tektrekkers.com. The organization using BATs may also control candidate and recruitment records stored in its ATS account.</p>

<h2>8. Sharing and Service Providers</h2>
<p>We do not sell or rent personal information or Google user data. Data may be processed by:</p>
<ul>
<li>Google, to complete OAuth authentication and send the email through Gmail;</li>
<li>our hosting, cloud infrastructure, database, backup, and security providers, to host and protect BATs;</li>
<li>authorized support or maintenance providers, where access is necessary to resolve a support or security issue; and</li>
<li>government, regulators, or law-enforcement authorities, where disclosure is required by applicable law.</li>
</ul>
<p>Service providers are permitted to process information only for the services they provide to us and subject to appropriate confidentiality and security obligations. We will update this policy if material changes to our service-provider arrangements require additional disclosure.</p>

<h2>9. User and Organization Responsibilities</h2>
<p>BATs is a tool for organizations and their authorized users. The organization connecting an email account is responsible for determining which messages should be sent, selecting recipients, ensuring the content is accurate, and complying with applicable privacy, employment, anti-spam, and electronic communications laws. Users should connect only accounts they own or are authorized to use.</p>
<p>Users must not use BATs to send unlawful, deceptive, abusive, fraudulent, phishing, or unsolicited bulk messages in violation of applicable law or Google's policies.</p>

<h2>10. Disconnecting Google and Revoking Access</h2>
<p>Users can revoke BATs' access through <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener noreferrer">Google Account permissions</a>. Users may also disconnect an account within BATs if that feature is available, or contact us at <a href="mailto:contact@tektrekkers.com">contact@tektrekkers.com</a>. Revocation prevents BATs from sending further messages using that authorization.</p>

<h2>11. International Processing</h2>
<p>Depending on the location of our infrastructure and service providers, information may be processed in countries other than the country where the user or organization is located. Where required, we take steps intended to ensure that such processing is subject to appropriate safeguards and applicable data-protection requirements.</p>

<h2>12. Children's Privacy</h2>
<p>BATs is a business application and is not directed to children. We do not knowingly collect personal information directly from children in connection with Gmail authorization.</p>

<h2>13. Changes to This Policy</h2>
<p>We may update this Privacy Policy to reflect changes in BATs, our data practices, or legal requirements. We will post the updated policy on this page and revise the effective date. Material changes will be communicated through the Service or another appropriate channel where required.</p>

<h2>14. Contact</h2>
<p>For privacy questions or requests, contact:</p>
<p><strong>TekTrekkers Solutions Private Limited</strong><br>
Email: <a href="mailto:contact@tektrekkers.com">contact@tektrekkers.com</a><br>
Website: <a href="https://bats.tektrekkers.com/appxbats/">https://bats.tektrekkers.com/appxbats/</a></p>

</article></main>
<footer class="site-footer"><div class="footer-inner">
<span>© <?= date('Y') ?> <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?>. All rights reserved.</span>
<span><a href="/appxbats/privacy-policy.php">Privacy</a> · <a href="/appxbats/terms.php">Terms</a> ·
<a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>">Contact</a></span>
</div></footer></body></html>
