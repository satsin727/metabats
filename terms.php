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
<title>Terms of Service | BATs</title>
<meta name="description" content="Terms of Service for the BATs applicant tracking system by TekTrekkers Solutions Private Limited.">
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
<a class="" href="/appxbats/privacy-policy.php">Privacy Policy</a>
<a class="active" href="/appxbats/terms.php">Terms of Service</a>
</nav></div></header>
<main class="container"><div class="eyebrow">BATs · Legal</div>
<h1>Terms of Service</h1><p class="intro">How BATs handles account connections and email-sending functionality.</p>
<div class="meta"><span><strong>Effective date:</strong> <?= htmlspecialchars($effectiveDate, ENT_QUOTES, 'UTF-8') ?></span>
<span><strong>Operated by:</strong> <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?></span></div>
<article class="content">

<h2>1. Agreement</h2>
<p>These Terms of Service ("Terms") govern access to and use of BATs, an applicant tracking system operated by TekTrekkers Solutions Private Limited ("TekTrekkers", "we", "us", or "our"). By accessing or using BATs, you agree to these Terms. If you use BATs on behalf of an organization, you represent that you are authorized to bind that organization to these Terms.</p>

<h2>2. Service Description</h2>
<p>BATs provides applicant tracking and recruitment workflow functionality. Where enabled, users may connect a Google account to send recruitment, candidate, interview, onboarding, and other business-related email updates from the email address associated with that authorized account.</p>
<p>For Gmail sending, BATs uses Google's OAuth 2.0 authorization and requests this Gmail API scope:</p>
<div class="scope"><code>https://www.googleapis.com/auth/gmail.send</code></div>
<p>This permission allows BATs to send email on the user's behalf. BATs does not request Gmail API permission to read or search inbox messages or manage mailbox content or settings.</p>

<h2>3. Google Account Connection and Authorization</h2>
<p>You must connect your Google account through Google's OAuth consent process. You must connect only an account you own or are authorized to use for your organization. You may revoke BATs' access at any time through <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener noreferrer">Google Account permissions</a>. If access is revoked, expires, or is otherwise unavailable, BATs will be unable to send email using that connection until it is authorized again.</p>
<p>BATs does not request or store your Google account password. Your use of Google services is also subject to Google's terms, policies, and technical restrictions.</p>

<h2>4. Authorized Email Sending</h2>
<p>When you connect an email account, you authorize BATs to submit messages through Gmail in accordance with the actions you take or the email workflows you configure in the ATS. You are responsible for reviewing and configuring automated notifications, templates, recipients, and triggers available to your organization.</p>
<p>You are responsible for ensuring that recipients are appropriate, message content is accurate, and the organization has a lawful basis and any required consent to send each communication. Email may be sent from the connected user's email address and may appear to recipients as a message sent by that user.</p>

<h2>5. Acceptable Use and Anti-Spam</h2>
<p>You must use BATs only for lawful purposes and must not:</p>
<ul>
<li>send spam, unsolicited bulk email, phishing, malware, fraudulent, deceptive, threatening, or unlawful content;</li>
<li>send marketing or promotional email without required consent or other lawful basis, or fail to provide legally required opt-out facilities;</li>
<li>misrepresent the sender, impersonate another person, or connect an account without authorization;</li>
<li>violate privacy, employment, data-protection, intellectual-property, or electronic-communications laws;</li>
<li>circumvent Google's sending limits, API policies, or security controls; or</li>
<li>interfere with the security, availability, or operation of BATs.</li>
</ul>
<p>We may investigate suspected misuse and suspend or restrict access where reasonably necessary to protect users, recipients, Google services, or BATs.</p>

<h2>6. Email Delivery and Third-Party Services</h2>
<p>Email sending depends on Google Gmail API and recipient mail systems. Delivery may be delayed, rejected, filtered as spam, or fail due to Google limits, account restrictions, invalid addresses, recipient settings, network issues, or third-party outages. We do not guarantee delivery, inbox placement, or uninterrupted availability.</p>
<p>Google may change or restrict its APIs, scopes, quotas, or account features. BATs' Gmail functionality may change or become unavailable as a result.</p>

<h2>7. Privacy and Google User Data</h2>
<p>Our collection and use of information is described in the <a href="/appxbats/privacy-policy.php">BATs Privacy Policy</a>. Our use and transfer of information received from Google APIs will comply with the Google API Services User Data Policy, including its Limited Use requirements.</p>

<h2>8. Organization and User Responsibilities</h2>
<p>Organizations are responsible for their recruitment processes, user permissions, candidate notices, lawful handling of candidate and employee information, retention settings, and the email content sent through their connected accounts. Users must protect their account credentials and promptly notify their organization and us if they suspect unauthorized use.</p>

<h2>9. Intellectual Property and User Content</h2>
<p>BATs and its software, design, branding, and related materials are owned by TekTrekkers or its licensors. Subject to these Terms, we grant authorized users a limited, non-exclusive, non-transferable right to use BATs for its intended business purpose. You or your organization retain rights in content you submit, subject to the rights needed for us to operate the Service.</p>

<h2>10. Suspension and Termination</h2>
<p>You may stop using BATs and revoke Google authorization at any time. We may suspend or terminate access where reasonably necessary due to a breach of these Terms, suspected unlawful activity, security risk, non-payment where applicable, legal requirement, or restrictions imposed by Google or another service provider.</p>

<h2>11. Disclaimer</h2>
<p>To the maximum extent permitted by law, BATs is provided on an "as is" and "as available" basis. We do not warrant that the Service will be uninterrupted, error-free, or compatible with every Google account or third-party system. We are not responsible for delivery failures or restrictions imposed by Google or recipient email providers.</p>

<h2>12. Limitation of Liability</h2>
<p>To the maximum extent permitted by applicable law, TekTrekkers will not be liable for indirect, incidental, special, exemplary, or consequential loss arising from use of BATs, including loss of profits, business interruption, or email delivery failures. Nothing in these Terms excludes or limits liability that cannot lawfully be excluded or limited.</p>

<h2>13. Changes to the Service or Terms</h2>
<p>We may modify BATs and these Terms from time to time. Updated Terms will be posted on this page with a revised effective date. Where required by law, we will provide notice of material changes. Continued use after changes take effect constitutes acceptance to the extent permitted by law.</p>

<h2>14. Governing Law and Jurisdiction</h2>
<p>These Terms are governed by the laws of India. Subject to mandatory applicable law, the courts having jurisdiction at the registered office of TekTrekkers Solutions Private Limited in India will have jurisdiction over disputes arising from these Terms.</p>

<h2>15. Contact</h2>
<p>For questions about these Terms, contact:</p>
<p><strong>TekTrekkers Solutions Private Limited</strong><br>
Email: <a href="mailto:contact@tektrekkers.com">contact@tektrekkers.com</a><br>
Website: <a href="https://bats.tektrekkers.com/appxbats/">https://bats.tektrekkers.com/appxbats/</a></p>

</article></main>
<footer class="site-footer"><div class="footer-inner">
<span>© <?= date('Y') ?> <?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?>. All rights reserved.</span>
<span><a href="/appxbats/privacy-policy.php">Privacy</a> · <a href="/appxbats/terms.php">Terms</a> ·
<a href="mailto:<?= htmlspecialchars($contactEmail, ENT_QUOTES, 'UTF-8') ?>">Contact</a></span>
</div></footer></body></html>
