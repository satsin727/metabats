<?php
/*
 * Application Emails - page controller + UI.
 * Route: admin.php?action=appemail
 * Pages: drafts, edit, review, templates, settings, oauth_connect, oauth_callback.
 * Independent from email_distribution*.php / email_lib.php.
 */
require_once __DIR__ . '/app_email_lib.php';

$user = aea_current_user();
aea_schema();
$selected = 'appemail';
$db = aea_db();
$isAdmin = (int)$user['level'] === 1;
$canSeeAll = in_array((int)$user['level'], [1, 2], true); // Admin and managers see all drafts.
$page = (string)($_GET['page'] ?? 'drafts');

/* ------------------------------------------- Requirement preview (AJAX JSON) */
if ($page === 'req_preview') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $draft = aea_draft((int)($_GET['id'] ?? 0));
        if (!$draft) throw new RuntimeException('Draft not found.');
        if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot open this draft.');
        $ctx = aea_draft_context((int)$draft['app_id']);
        $jobType = aea_jobtype_label($draft['jobtype'] ?? 0);
        if ($jobType === '') $jobType = (string)($draft['emp_type'] ?? '');
        $cname = trim(($draft['cfname'] ?? '') . ' ' . ($draft['cmname'] ?? '') . ' ' . ($draft['clname'] ?? ''));
        $rows = [
            'SM' => (string)($draft['sm_name'] ?? ''),
            'Candidate' => $cname,
            'Requirement ID' => (string)($draft['reqid'] ?? ''),
            'Job Title' => (string)($draft['job_title'] ?? ''),
            'Location' => (string)($draft['rlocation'] ?? ''),
            'Duration' => (string)($draft['rduration'] ?? ''),
            'Job Type' => $jobType,
            'End Client' => (string)($draft['rend_client'] ?? ''),
            'Client Email' => trim((string)($draft['client_email'] ?? '') . (!empty($draft['companyname']) ? ' (' . $draft['companyname'] . ')' : '')),
        ];
        $html = '<div class="scroll"><table class="aea-meta">';
        foreach ($rows as $k => $v) {
            if (trim($v) === '') continue;
            $html .= '<tr><th>' . aea_h($k) . '</th><td>' . aea_h($v) . '</td></tr>';
        }
        $pvAtts = aea_attachments((int)$draft['id']);
        if ($pvAtts) {
            $html .= '<tr><th>Resume</th><td>';
            foreach ($pvAtts as $att) {
                $aid = (int)$att['id'];
                $html .= '<div><a href="admin.php?action=appemail&amp;page=resume&amp;id=' . $aid . '" target="_blank" rel="noopener">' . aea_h($att['file_name']) . '</a> '
                    . '<a href="admin.php?action=appemail&amp;page=resume&amp;id=' . $aid . '&amp;dl=1">Download</a></div>';
            }
            $html .= '</td></tr>';
        }
        $html .= '</table></div>';
        $jdValues = [
            aea_clean_text_value($draft['job_title'] ?? ''),
            aea_clean_text_value($draft['rlocation'] ?? ''),
            aea_clean_text_value($draft['rduration'] ?? ''),
            $jobType,
            aea_clean_text_value($draft['rend_client'] ?? ''),
            aea_clean_text_value($draft['companyname'] ?? ''),
        ];
        $jd = aea_job_description_html((string)($ctx['rdesc'] ?? ''), $jdValues);
        $html .= '<h4 style="margin:16px 0 8px;">Job Description</h4>';
        $html .= $jd !== '' ? $jd : '<p class="muted">No job description for this requirement.</p>';
        echo json_encode(['ok' => true, 'title' => (string)($draft['job_title'] ?? 'Requirement'), 'html' => $html]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

/* ------------------------------------------------ Resume view / download */
if ($page === 'resume') {
    try {
        $att = aea_attachment((int)($_GET['id'] ?? 0));
        if (!$att) throw new RuntimeException('Resume not found.');
        $draft = aea_draft((int)$att['draft_id']);
        if (!$draft) throw new RuntimeException('Draft not found for this resume.');
        if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot open this resume.');
        $data = aea_attachment_bytes($att);
        $name = preg_replace('/[^A-Za-z0-9 ._()-]/', '_', (string)$att['file_name']);
        if ($name === '' || $name === null) $name = 'resume';
        $mime = preg_replace('~[^A-Za-z0-9/+.-]~', '', (string)($att['mime_type'] ?: 'application/octet-stream'));
        if ($mime === '') $mime = 'application/octet-stream';
        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($data));
        header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo $data;
    } catch (Throwable $e) {
        while (ob_get_level() > 0) { ob_end_clean(); }
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo $e->getMessage();
    }
    exit;
}

$allowedPages = ['drafts', 'edit', 'review', 'templates', 'ccgroups', 'settings'];
if (!in_array($page, $allowedPages, true)) $page = 'drafts';

/* ------------------------------------------------ OAuth (redirects, no HTML) */
if ($page === 'oauth_connect') {
    try { aea_oauth_start(); }
    catch (Throwable $e) { aea_redirect('settings', '', $e->getMessage()); }
}
if ($page === 'oauth_callback') {
    try {
        $connectedEmail = aea_oauth_callback((int)$user['uid']);
        aea_redirect('settings', 'Gmail connected: ' . $connectedEmail);
    } catch (Throwable $e) {
        aea_redirect('settings', '', $e->getMessage());
    }
}

$notice = trim((string)($_GET['notice'] ?? ''));
$error = trim((string)($_GET['err'] ?? ''));
$op = '';
$postError = '';

/* ------------------------------------------------------------ POST handling */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['op'] ?? '') === 'ajax_upload_resume') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        aea_verify_csrf();
        $id = (int)($_POST['draft_id'] ?? 0);
        $draft = aea_draft($id);
        if (!$draft) throw new RuntimeException('Draft not found.');
        if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot edit this draft.');
        if ($draft['status'] === 'sent') throw new RuntimeException('This email was already sent and cannot be changed.');
        $f = $_FILES['resume_file'] ?? null;
        if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Choose a resume file first.');
        }
        aea_handle_upload($id);
        $atts = aea_attachments($id);
        $names = array_map(static function ($a) { return (string)$a['file_name']; }, $atts);
        $list = array_map(static function ($a) { return ['id' => (int)$a['id'], 'name' => (string)$a['file_name']]; }, $atts);
        echo json_encode(['ok' => true, 'names' => $names, 'atts' => $list]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['op'] ?? '') === 'ajax_delete_draft') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        aea_verify_csrf();
        $id = (int)($_POST['draft_id'] ?? 0);
        $draft = aea_draft($id);
        if (!$draft) throw new RuntimeException('Draft not found.');
        if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot delete this draft.');
        if ($draft['status'] === 'sent') throw new RuntimeException('Sent emails cannot be deleted.');
        foreach (aea_attachments($id) as $a) aea_delete_attachment($id, (int)$a['id']);
        $db->prepare('DELETE FROM aea_drafts WHERE id = ?')->execute([$id]);
        echo json_encode(['ok' => true, 'id' => $id]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['op'] ?? '') === 'ajax_send_draft') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        aea_verify_csrf();
        $id = (int)($_POST['draft_id'] ?? 0);
        $draft = aea_draft($id);
        if (!$draft) throw new RuntimeException('Draft not found.');
        if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot send this draft.');
        if ($draft['status'] === 'sent') throw new RuntimeException('This email was already sent.');
        if (!aea_attachments($id)) throw new RuntimeException('Upload a resume before sending this email.');
        aea_send_draft($id);
        $fresh = aea_draft($id);
        echo json_encode(['ok' => true, 'id' => $id, 'sent_label' => aea_local($fresh['sent_at'] ?? '')]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['op'] ?? '') === 'ajax_resend_draft') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        aea_verify_csrf();
        $id = (int)($_POST['draft_id'] ?? 0);
        $draft = aea_draft($id);
        if (!$draft) throw new RuntimeException('Draft not found.');
        if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot resend this email.');
        if ($draft['status'] !== 'sent') throw new RuntimeException('Only sent emails can be resent.');
        aea_resend_draft($id);
        $fresh = aea_draft($id);
        echo json_encode(['ok' => true, 'id' => $id, 'sent_label' => aea_local($fresh['sent_at'] ?? '')]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $op = (string)($_POST['op'] ?? '');
    try {
        aea_verify_csrf();

        if (in_array($op, ['save', 'review', 'send'], true)) {
            $id = (int)($_POST['draft_id'] ?? 0);
            $draft = aea_draft($id);
            if (!$draft) throw new RuntimeException('Draft not found.');
            if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot edit this draft.');
            if ($draft['status'] === 'sent') throw new RuntimeException('This email was already sent and cannot be edited.');

            $from = trim((string)($_POST['from_email'] ?? ''));
            if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid From email address.');
            $sendMethod = (string)($_POST['send_method'] ?? 'gmail');
            if (!in_array($sendMethod, ['gmail', 'smtp'], true)) $sendMethod = 'gmail';
            if ($sendMethod === 'smtp' && aea_smtp_configured()) {
                [$smtpFromEmail] = aea_smtp_sender();
                $from = $smtpFromEmail;
            }
            $to = aea_parse_emails((string)($_POST['to_email'] ?? ''), 'To');
            if (strpos($to, ',') !== false) throw new RuntimeException('Only one To address is allowed.');
            $cc = aea_parse_emails((string)($_POST['cc_emails'] ?? ''), 'CC');
            $bcc = aea_parse_emails((string)($_POST['bcc_emails'] ?? ''), 'BCC');
            $subject = trim((string)($_POST['subject'] ?? ''));
            if (strlen($subject) > 255) throw new RuntimeException('Subject must be 255 characters or fewer.');
            $body = aea_normalize_email_html((string)($_POST['body'] ?? ''));
            $templateId = (int)($_POST['template_id'] ?? 0);

            if ($op === 'review' || $op === 'send') {
                if ($sendMethod === 'smtp') {
                    if (!aea_smtp_configured()) throw new RuntimeException('SMTP is not configured. Save the SMTP server, From email and password in Settings, or choose Gmail API.');
                    [$smtpFromEmail] = aea_smtp_sender();
                    $from = $smtpFromEmail;
                } elseif ($from === '' && aea_smtp_configured()) {
                    // Default From is the SMTP From when no Gmail account is selected.
                    $sendMethod = 'smtp';
                    [$smtpFromEmail] = aea_smtp_sender();
                    $from = $smtpFromEmail;
                } elseif ($from === '') {
                    throw new RuntimeException('Select a From Gmail address before continuing.');
                }
                if ($to === '') throw new RuntimeException('Add a To email address before continuing.');
                if ($subject === '') throw new RuntimeException('Subject is required.');
            }

            $db->prepare('UPDATE aea_drafts SET from_email = ?, to_email = ?, cc_emails = ?, bcc_emails = ?, subject = ?, body = ?, template_id = ?, send_method = ?, updated_at = ? WHERE id = ?')
               ->execute([$from, $to, $cc, $bcc, $subject, $body, $templateId, $sendMethod, aea_now(), $id]);

            foreach ((array)($_POST['remove_att'] ?? []) as $attId) {
                aea_delete_attachment($id, (int)$attId);
            }
            if (!empty($_POST['attach_consultant_resume'])) {
                aea_attach_consultant_resume($id, (int)$draft['consultant_id']);
            }
            aea_handle_upload($id);

            if ($op === 'send') {
                aea_send_draft($id);
                aea_redirect('review', 'Email sent successfully.', '', $id);
            }
            if ($op === 'review') {
                aea_redirect('review', 'Draft saved. Check the email and click Send Email.', '', $id);
            }
            aea_redirect('edit', 'Draft saved.', '', $id);
        }

        if ($op === 'apply_template') {
            $id = (int)($_POST['draft_id'] ?? 0);
            $draft = aea_draft($id);
            if (!$draft) throw new RuntimeException('Draft not found.');
            if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot edit this draft.');
            if ($draft['status'] === 'sent') throw new RuntimeException('This email was already sent and cannot be edited.');
            $tid = (int)($_POST['template_id'] ?? 0);
            $q = $db->prepare('SELECT * FROM aea_templates WHERE id = ? AND active = 1');
            $q->execute([$tid]);
            $tpl = $q->fetch();
            if (!$tpl) throw new RuntimeException('Select a template to apply.');
            $ctx = aea_draft_context((int)$draft['app_id']);
            if (!$ctx) throw new RuntimeException('Application details were not found for this draft.');
            [$newSubject, $newBody] = aea_render_template($tpl, $ctx);
            $defs = aea_template_defaults($tpl, $ctx);
            $toEmail = (string)($draft['to_email'] ?? '');
            $ccEmails = (string)($draft['cc_emails'] ?? '');
            $bccEmails = (string)($draft['bcc_emails'] ?? '');
            if ($toEmail === '' && $defs['to'] !== '') $toEmail = $defs['to'];
            if ($ccEmails === '' && $defs['cc'] !== '') $ccEmails = $defs['cc'];
            if ($bccEmails === '' && $defs['bcc'] !== '') $bccEmails = $defs['bcc'];
            $db->prepare('UPDATE aea_drafts SET to_email = ?, cc_emails = ?, bcc_emails = ?, subject = ?, body = ?, template_id = ?, updated_at = ? WHERE id = ?')
               ->execute([$toEmail, $ccEmails, $bccEmails, $newSubject, $newBody, $tid, aea_now(), $id]);
            aea_redirect('edit', 'Template applied. Check the email before you send it.', '', $id);
        }

        if ($op === 'confirm_resend') {
            $id = (int)($_POST['draft_id'] ?? 0);
            $draft = aea_draft($id);
            if (!$draft) throw new RuntimeException('Draft not found.');
            if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot resend this email.');
            aea_resend_draft($id);
            $backPage = ((string)($_POST['return_page'] ?? '') === 'edit') ? 'edit' : 'review';
            aea_redirect($backPage, 'Email sent again.', '', $id);
        }

        if ($op === 'confirm_send') {
            $id = (int)($_POST['draft_id'] ?? 0);
            $draft = aea_draft($id);
            if (!$draft) throw new RuntimeException('Draft not found.');
            if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot send this draft.');
            aea_send_draft($id);
            aea_redirect('review', 'Email sent successfully.', '', $id);
        }

        if ($op === 'draft_delete') {
            $id = (int)($_POST['draft_id'] ?? 0);
            $draft = aea_draft($id);
            if (!$draft) throw new RuntimeException('Draft not found.');
            if (!aea_can_edit($user, $draft)) throw new RuntimeException('You cannot delete this draft.');
            if ($draft['status'] === 'sent') throw new RuntimeException('Sent emails cannot be deleted.');
            foreach (aea_attachments($id) as $a) aea_delete_attachment($id, (int)$a['id']);
            $db->prepare('DELETE FROM aea_drafts WHERE id = ?')->execute([$id]);
            aea_redirect('drafts', 'Draft deleted.');
        }

        if ($op === 'bulk_apply_template' || $op === 'bulk_delete') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['draft_ids'] ?? [])))));
            if (!$ids) throw new RuntimeException('Select at least one draft first.');
            if ($op === 'bulk_apply_template') {
                $tid = (int)($_POST['template_id'] ?? 0);
                $q = $db->prepare('SELECT * FROM aea_templates WHERE id = ? AND active = 1');
                $q->execute([$tid]);
                $tpl = $q->fetch();
                if (!$tpl) throw new RuntimeException('Select a template to apply.');
                $done = 0;
                $skipped = 0;
                foreach ($ids as $id) {
                    $draft = aea_draft($id);
                    if (!$draft || !aea_can_edit($user, $draft) || $draft['status'] === 'sent') { $skipped++; continue; }
                    $ctx = aea_draft_context((int)$draft['app_id']);
                    if (!$ctx) { $skipped++; continue; }
                    [$newSubject, $newBody] = aea_render_template($tpl, $ctx);
                    $defs = aea_template_defaults($tpl, $ctx);
                    $toEmail = (string)($draft['to_email'] ?? '');
                    $ccEmails = (string)($draft['cc_emails'] ?? '');
                    $bccEmails = (string)($draft['bcc_emails'] ?? '');
                    if ($toEmail === '' && $defs['to'] !== '') $toEmail = $defs['to'];
                    if ($ccEmails === '' && $defs['cc'] !== '') $ccEmails = $defs['cc'];
                    if ($bccEmails === '' && $defs['bcc'] !== '') $bccEmails = $defs['bcc'];
                    $db->prepare('UPDATE aea_drafts SET to_email = ?, cc_emails = ?, bcc_emails = ?, subject = ?, body = ?, template_id = ?, updated_at = ? WHERE id = ?')
                       ->execute([$toEmail, $ccEmails, $bccEmails, $newSubject, $newBody, $tid, aea_now(), $id]);
                    $done++;
                }
                $msg = 'Template applied to ' . $done . ' draft' . ($done === 1 ? '' : 's') . '.';
                if ($skipped > 0) $msg .= ' Skipped ' . $skipped . ' draft' . ($skipped === 1 ? '' : 's') . ' (sent, missing details or no access).';
                aea_redirect('drafts', $msg);
            }
            $done = 0;
            $skipped = 0;
            foreach ($ids as $id) {
                $draft = aea_draft($id);
                if (!$draft || !aea_can_edit($user, $draft) || $draft['status'] === 'sent') { $skipped++; continue; }
                foreach (aea_attachments($id) as $a) aea_delete_attachment($id, (int)$a['id']);
                $db->prepare('DELETE FROM aea_drafts WHERE id = ?')->execute([$id]);
                $done++;
            }
            $msg = 'Deleted ' . $done . ' draft' . ($done === 1 ? '' : 's') . '.';
            if ($skipped > 0) $msg .= ' Skipped ' . $skipped . ' draft' . ($skipped === 1 ? '' : 's') . ' (sent or no access).';
            aea_redirect('drafts', $msg);
        }

        if ($op === 'bulk_send') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['draft_ids'] ?? [])))));
            if (!$ids) throw new RuntimeException('Select at least one draft first.');
            $sent = 0;
            $noResume = 0;
            $skipped = 0;
            $errors = [];
            foreach ($ids as $id) {
                $draft = aea_draft($id);
                if (!$draft || !aea_can_edit($user, $draft) || $draft['status'] === 'sent') { $skipped++; continue; }
                if (!aea_attachments($id)) { $noResume++; continue; }
                try {
                    aea_send_draft($id);
                    $sent++;
                } catch (Throwable $e) {
                    $errors[] = 'Draft #' . $id . ': ' . $e->getMessage();
                }
            }
            $msg = 'Sent ' . $sent . ' email' . ($sent === 1 ? '' : 's') . '.';
            if ($noResume > 0) $msg .= ' Skipped ' . $noResume . ' draft' . ($noResume === 1 ? '' : 's') . ' without an uploaded resume.';
            if ($skipped > 0) $msg .= ' Skipped ' . $skipped . ' draft' . ($skipped === 1 ? '' : 's') . ' (sent or no access).';
            if ($errors) {
                aea_redirect('drafts', '', substr($msg . ' Failed: ' . implode(' | ', $errors), 0, 500));
            }
            aea_redirect('drafts', $msg);
        }

        if ($op === 'template_save') {
            if (!$isAdmin) throw new RuntimeException('Only administrators can manage templates.');
            $tid = (int)($_POST['template_id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $subject = trim((string)($_POST['subject'] ?? ''));
            $body = aea_normalize_email_html((string)($_POST['body'] ?? ''));
            if ($name === '' || $subject === '' || trim(strip_tags($body)) === '') {
                throw new RuntimeException('Template name, subject and body are required.');
            }
            if (strlen($name) > 150) throw new RuntimeException('Template name must be 150 characters or fewer.');
            if (strlen($subject) > 255) throw new RuntimeException('Template subject must be 255 characters or fewer.');
            $defTo = aea_parse_template_emails((string)($_POST['default_to'] ?? ''), 'default To');
            if (strpos($defTo, ',') !== false) throw new RuntimeException('Only one default To address or placeholder is allowed in a template.');
            $defCc = aea_parse_template_emails((string)($_POST['default_cc'] ?? ''), 'default CC');
            $defBcc = aea_parse_template_emails((string)($_POST['default_bcc'] ?? ''), 'default BCC');
            $isDefault = !empty($_POST['is_default']) ? 1 : 0;
            $active = (isset($_POST['active']) || $tid === 0) ? 1 : 0;
            $now = aea_now();
            $db->beginTransaction();
            try {
                if ($isDefault) $db->exec('UPDATE aea_templates SET is_default = 0');
                if ($tid > 0) {
                    $db->prepare('UPDATE aea_templates SET name = ?, subject = ?, body = ?, default_to = ?, default_cc = ?, default_bcc = ?, is_default = ?, active = ?, updated_at = ? WHERE id = ?')
                       ->execute([$name, $subject, $body, $defTo, $defCc, $defBcc, $isDefault, $active, $now, $tid]);
                } else {
                    $db->prepare('INSERT INTO aea_templates (name, subject, body, default_to, default_cc, default_bcc, is_default, active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                       ->execute([$name, $subject, $body, $defTo, $defCc, $defBcc, $isDefault, $active, $now, $now]);
                    $tid = (int)$db->lastInsertId();
                }
                if ($isDefault) $db->prepare('UPDATE aea_settings SET default_template_id = ? WHERE id = 1')->execute([$tid]);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
            aea_redirect('templates', 'Template saved.');
        }

        if ($op === 'template_delete') {
            if (!$isAdmin) throw new RuntimeException('Only administrators can manage templates.');
            $tid = (int)($_POST['template_id'] ?? 0);
            if ($tid <= 0) throw new RuntimeException('Invalid template.');
            $q = $db->prepare('SELECT is_default FROM aea_templates WHERE id = ?');
            $q->execute([$tid]);
            $row = $q->fetch();
            if (!$row) throw new RuntimeException('Template not found.');
            if ((int)$row['is_default'] === 1) throw new RuntimeException('The default template cannot be deleted. Set another default first.');
            $db->prepare('DELETE FROM aea_templates WHERE id = ?')->execute([$tid]);
            $db->prepare('UPDATE aea_settings SET default_template_id = 0 WHERE id = 1 AND default_template_id = ?')->execute([$tid]);
            aea_redirect('templates', 'Template deleted.');
        }

        if ($op === 'cc_group_save') {
            if (!$isAdmin) throw new RuntimeException('Only administrators can manage CC groups.');
            $gid = (int)($_POST['group_id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') throw new RuntimeException('CC group name is required.');
            if (strlen($name) > 150) throw new RuntimeException('CC group name must be 150 characters or fewer.');
            $emails = aea_parse_emails((string)($_POST['emails'] ?? ''), 'CC group');
            if ($emails === '') throw new RuntimeException('Add at least one email address to the CC group.');
            $isDefault = !empty($_POST['is_default']) ? 1 : 0;
            $active = (isset($_POST['active']) || $gid === 0) ? 1 : 0;
            $now = aea_now();
            $db->beginTransaction();
            try {
                if ($isDefault) $db->exec('UPDATE aea_cc_groups SET is_default = 0');
                if ($gid > 0) {
                    $db->prepare('UPDATE aea_cc_groups SET name = ?, emails = ?, is_default = ?, active = ?, updated_at = ? WHERE id = ?')
                       ->execute([$name, $emails, $isDefault, $active, $now, $gid]);
                } else {
                    $db->prepare('INSERT INTO aea_cc_groups (name, emails, is_default, active, created_at, updated_at) VALUES (?,?,?,?,?,?)')
                       ->execute([$name, $emails, $isDefault, $active, $now, $now]);
                    $gid = (int)$db->lastInsertId();
                }
                if ($isDefault) $db->prepare('UPDATE aea_settings SET default_cc_group_id = ? WHERE id = 1')->execute([$gid]);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
            aea_redirect('ccgroups', 'CC group saved.');
        }

        if ($op === 'cc_group_toggle') {
            if (!$isAdmin) throw new RuntimeException('Only administrators can change CC groups.');
            $gid = (int)($_POST['group_id'] ?? 0);
            $db->prepare('UPDATE aea_cc_groups SET active = IF(active = 1, 0, 1), updated_at = ? WHERE id = ?')->execute([aea_now(), $gid]);
            aea_redirect('ccgroups', 'CC group updated.');
        }

        if ($op === 'cc_group_delete') {
            if (!$isAdmin) throw new RuntimeException('Only administrators can delete CC groups.');
            $gid = (int)($_POST['group_id'] ?? 0);
            if ($gid <= 0) throw new RuntimeException('Invalid CC group.');
            $q = $db->prepare('SELECT name FROM aea_cc_groups WHERE id = ?');
            $q->execute([$gid]);
            if (!$q->fetch()) throw new RuntimeException('CC group not found.');
            $db->prepare('DELETE FROM aea_cc_groups WHERE id = ?')->execute([$gid]);
            $db->prepare('UPDATE aea_settings SET default_cc_group_id = 0 WHERE id = 1 AND default_cc_group_id = ?')->execute([$gid]);
            aea_redirect('ccgroups', 'CC group deleted.');
        }

        if ($op === 'settings_save') {
            if (!$isAdmin) throw new RuntimeException('Only administrators can change these settings.');
            $ccGroupId = (int)($_POST['default_cc_group_id'] ?? 0);
            if ($ccGroupId > 0) {
                $chk = $db->prepare('SELECT COUNT(*) FROM aea_cc_groups WHERE id = ? AND active = 1');
                $chk->execute([$ccGroupId]);
                if (!(int)$chk->fetchColumn()) $ccGroupId = 0;
            }
            $tid = (int)($_POST['default_template_id'] ?? 0);
            if ($tid > 0) {
                $chk = $db->prepare('SELECT COUNT(*) FROM aea_templates WHERE id = ? AND active = 1');
                $chk->execute([$tid]);
                if (!(int)$chk->fetchColumn()) $tid = 0;
            }
            $clientId = trim((string)($_POST['google_client_id'] ?? ''));
            if (strlen($clientId) > 255) throw new RuntimeException('Google Client ID is too long.');
            $secret = trim((string)($_POST['google_client_secret'] ?? ''));
            $secretEnc = $secret !== '' ? aea_encrypt($secret) : null;
            $clearSecret = !empty($_POST['clear_google_secret']) ? 1 : 0;

            $smtpHost = trim((string)($_POST['smtp_host'] ?? ''));
            if ($smtpHost !== '' && !preg_match('/^[A-Za-z0-9.-]{3,150}$/', $smtpHost)) {
                throw new RuntimeException('Invalid SMTP server name.');
            }
            $smtpPort = max(1, min(65535, (int)($_POST['smtp_port'] ?? 587)));
            $smtpSecure = (string)($_POST['smtp_secure'] ?? 'tls');
            if (!in_array($smtpSecure, ['tls', 'ssl', 'none'], true)) $smtpSecure = 'tls';
            $smtpUsername = trim((string)($_POST['smtp_username'] ?? ''));
            if (strlen($smtpUsername) > 254) throw new RuntimeException('SMTP username is too long.');
            $smtpFromEmail = trim((string)($_POST['smtp_from_email'] ?? ''));
            if ($smtpFromEmail !== '' && !filter_var($smtpFromEmail, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Invalid SMTP From email address.');
            }
            $smtpFromName = trim((string)($_POST['smtp_from_name'] ?? ''));
            if (strlen($smtpFromName) > 150) throw new RuntimeException('SMTP From name must be 150 characters or fewer.');
            $smtpPass = trim((string)($_POST['smtp_password'] ?? ''));
            $smtpPassEnc = $smtpPass !== '' ? aea_encrypt($smtpPass) : null;
            $clearSmtpPass = !empty($_POST['clear_smtp_password']) ? 1 : 0;
            $defaultSendMethod = (($_POST['default_send_method'] ?? 'gmail') === 'smtp') ? 'smtp' : 'gmail';

            $db->prepare('UPDATE aea_settings SET default_cc_group_id = ?, default_template_id = ?, google_client_id = ?,
                    google_client_secret_enc = CASE WHEN ? = 1 THEN NULL ELSE COALESCE(?, google_client_secret_enc) END,
                    smtp_host = ?, smtp_port = ?, smtp_secure = ?, smtp_username = ?, smtp_from_email = ?, smtp_from_name = ?, default_send_method = ?,
                    smtp_password_enc = CASE WHEN ? = 1 THEN NULL ELSE COALESCE(?, smtp_password_enc) END,
                    updated_by = ?, updated_at = ? WHERE id = 1')
               ->execute([$ccGroupId, $tid, $clientId, $clearSecret, $secretEnc,
                   $smtpHost, $smtpPort, $smtpSecure, $smtpUsername, $smtpFromEmail, $smtpFromName, $defaultSendMethod,
                   $clearSmtpPass, $smtpPassEnc, (int)$user['uid'], aea_now()]);
            aea_redirect('settings', 'Settings saved.');
        }

        if ($op === 'token_toggle') {
            if (!$isAdmin) throw new RuntimeException('Only administrators can change a Gmail connection.');
            $tid = (int)($_POST['token_id'] ?? 0);
            $db->prepare('UPDATE aea_tokens SET active = IF(active = 1, 0, 1), updated_at = ? WHERE id = ?')->execute([aea_now(), $tid]);
            aea_redirect('settings', 'Gmail connection updated.');
        }

        if ($op === 'token_delete') {
            if (!$isAdmin) throw new RuntimeException('Only administrators can remove a Gmail connection.');
            $tid = (int)($_POST['token_id'] ?? 0);
            $db->prepare('DELETE FROM aea_tokens WHERE id = ?')->execute([$tid]);
            aea_redirect('settings', 'Gmail connection removed.');
        }

        throw new RuntimeException('Unknown action.');
    } catch (Throwable $e) {
        $postError = $e->getMessage();
        $error = $postError;
    }
}

/* --------------------------------------------------------- page data load */
$draft = null;
$drafts = [];
$templates = [];
$activeTemplates = [];

if ($page === 'edit' || $page === 'review') {
    $draftId = (int)($_GET['id'] ?? 0);
    if ($draftId <= 0 && isset($_POST['draft_id'])) $draftId = (int)$_POST['draft_id'];
    $draft = $draftId > 0 ? aea_draft($draftId) : null;
    if (!$draft) {
        if ($error === '') $error = 'Draft not found.';
        $page = 'drafts';
    } elseif (!aea_can_edit($user, $draft)) {
        if ($error === '') $error = 'You cannot open this draft.';
        $draft = null;
        $page = 'drafts';
    } elseif ($page === 'edit' && $postError !== '' && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($op, ['save', 'review', 'send'], true)) {
        // Keep what was typed when validation failed before saving.
        $draft['from_email'] = trim((string)($_POST['from_email'] ?? $draft['from_email']));
        $draft['to_email'] = trim((string)($_POST['to_email'] ?? $draft['to_email']));
        $draft['cc_emails'] = trim((string)($_POST['cc_emails'] ?? $draft['cc_emails']));
        $draft['bcc_emails'] = trim((string)($_POST['bcc_emails'] ?? $draft['bcc_emails']));
        $draft['subject'] = trim((string)($_POST['subject'] ?? $draft['subject']));
        $draft['body'] = (string)($_POST['body'] ?? $draft['body']);
    }
}

$draftAtts = [];
$todayDate = date('Y-m-d');
$draftDate = (string)($_GET['date'] ?? $todayDate);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $draftDate) || !strtotime($draftDate)) $draftDate = $todayDate;
$perPageOpts = [25, 50, 100];
$perPage = (int)($_GET['per_page'] ?? 25);
if (!in_array($perPage, $perPageOpts, true)) $perPage = 25;
$listPage = max(1, (int)($_GET['p'] ?? 1));
$draftTotal = 0;
$draftPages = 1;
$draftShownFrom = 0;
$draftShownTo = 0;
if ($page === 'drafts') {
    // Local day boundaries (America/Chicago) converted to UTC for created_at.
    $tz = new DateTimeZone(date_default_timezone_get());
    $utc = new DateTimeZone('UTC');
    $dayStart = new DateTime($draftDate . ' 00:00:00', $tz);
    $dayEnd = new DateTime($draftDate . ' 00:00:00', $tz);
    $dayEnd->modify('+1 day');
    $startUtc = $dayStart->setTimezone($utc)->format('Y-m-d H:i:s');
    $endUtc = $dayEnd->setTimezone($utc)->format('Y-m-d H:i:s');

    $where = ['d.created_at >= ?', 'd.created_at < ?'];
    $params = [$startUtc, $endUtc];
    if (!$canSeeAll) {
        $where[] = '(d.created_by = ? OR d.sm_uid = ?)';
        $params[] = (int)$user['uid'];
        $params[] = (int)$user['uid'];
    }
    $whereSql = implode(' AND ', $where);
    $countQ = $db->prepare('SELECT COUNT(*) FROM aea_drafts d WHERE ' . $whereSql);
    $countQ->execute($params);
    $draftTotal = (int)$countQ->fetchColumn();
    $draftPages = max(1, (int)ceil($draftTotal / $perPage));
    if ($listPage > $draftPages) $listPage = $draftPages;
    $offset = ($listPage - 1) * $perPage;
    $q = $db->prepare("SELECT d.*, r.job_title, r.rlocation, r.rduration, c.cfname, c.clname, c.cmname,
            sm.name AS sm_name, creator.name AS creator_name, cl.remail AS client_email, cl.companyname
        FROM aea_drafts d
        LEFT JOIN req r ON r.reqid = d.reqid
        LEFT JOIN consultants c ON c.cid = d.consultant_id
        LEFT JOIN users sm ON sm.uid = d.sm_uid
        LEFT JOIN users creator ON creator.uid = d.created_by
        LEFT JOIN clients cl ON cl.cid = r.cid
        WHERE $whereSql
        ORDER BY d.id DESC
        LIMIT $perPage OFFSET $offset");
    $q->execute($params);
    $drafts = $q->fetchAll();
    if ($drafts) {
        $draftShownFrom = $offset + 1;
        $draftShownTo = $offset + count($drafts);
        $ids = implode(',', array_map('intval', array_column($drafts, 'id')));
        foreach ($db->query("SELECT * FROM aea_attachments WHERE draft_id IN ($ids) ORDER BY draft_id, id")->fetchAll() as $a) {
            $draftAtts[(int)$a['draft_id']][] = $a;
        }
    }
}

if ($page === 'templates') {
    $templates = $db->query('SELECT * FROM aea_templates ORDER BY is_default DESC, name ASC')->fetchAll();
    $activeTemplates = array_values(array_filter($templates, static fn($t) => (int)$t['active'] === 1));
}

$settings = aea_settings();
$allActiveTemplates = $db->query('SELECT * FROM aea_templates WHERE active = 1 ORDER BY is_default DESC, name ASC')->fetchAll();
$allCcGroups = aea_cc_groups(false);
$activeCcGroups = array_values(array_filter($allCcGroups, static fn($g) => (int)$g['active'] === 1));

$tokens = [];
if ($page === 'edit') {
    // Every active connected mailbox can be selected as From (send from a different user).
    $tokens = $db->query('SELECT t.*, u.name AS owner_name FROM aea_tokens t LEFT JOIN users u ON u.uid = t.user_id ORDER BY t.active DESC, t.email ASC')->fetchAll();
} elseif ($page === 'settings') {
    if ($isAdmin) {
        $tokens = $db->query('SELECT t.*, u.name AS owner_name FROM aea_tokens t LEFT JOIN users u ON u.uid = t.user_id ORDER BY t.active DESC, t.email ASC')->fetchAll();
    } else {
        $q = $db->prepare('SELECT t.*, u.name AS owner_name FROM aea_tokens t LEFT JOIN users u ON u.uid = t.user_id WHERE t.user_id = ? ORDER BY t.active DESC, t.email ASC');
        $q->execute([(int)$user['uid']]);
        $tokens = $q->fetchAll();
    }
}

$csrf = aea_csrf();

require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/menu.php';
?>
<style>
.aea-wrap { width: 100%; max-width: 1400px; margin: 0 auto; padding: 0 0 32px; box-sizing: border-box; min-width: 0; }
.aea-wrap *, .aea-wrap *::before, .aea-wrap *::after { box-sizing: border-box; }
.aea-wrap h2 { margin: 0 0 6px; font-size: 25px; line-height: 1.3; }
.aea-wrap .panel { min-width: 0; width: 100%; border: 1px solid #dce2e8; border-radius: 8px; padding: 18px; margin: 14px 0; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.03); }
.aea-wrap .panel h4 { margin-top: 0; margin-bottom: 14px; }
.aea-wrap input:not([type=checkbox]):not([type=radio]), .aea-wrap select, .aea-wrap textarea { max-width: 100%; padding: 7px 9px; border: 1px solid #cbd3db; border-radius: 4px; }
.aea-wrap input[type=text], .aea-wrap input[type=email], .aea-wrap input[type=password] { width: 100%; }
.aea-wrap .aea-nav { display: flex; flex-wrap: wrap; gap: 7px; margin-bottom: 16px; }
.aea-wrap .aea-nav .btn.active { background: #1f4e8c; color: #fff; border-color: #1f4e8c; }
.aea-wrap table { width: 100%; border-collapse: collapse; }
.aea-wrap th, .aea-wrap td { padding: 9px 8px; border-bottom: 1px solid #e3e8ed; text-align: left; vertical-align: top; }
.aea-wrap th { white-space: nowrap; background: #f7f9fb; }
.aea-wrap .scroll { width: 100%; overflow-x: auto; }
.aea-wrap .scroll table { min-width: 900px; }
.aea-wrap .muted { color: #667085; font-size: 13px; }
.aea-wrap .aea-field { margin-bottom: 12px; }
.aea-wrap .aea-field label { display: block; font-weight: 600; margin-bottom: 4px; }
.aea-wrap .aea-grid { display: flex; flex-wrap: wrap; gap: 12px 16px; }
.aea-wrap .aea-grid > div { flex: 1 1 220px; min-width: 0; }
.aea-wrap .aea-preview { background: #fff; border: 1px solid #dce2e8; border-radius: 6px; padding: 18px; max-width: 820px; overflow-wrap: break-word; }
.aea-wrap .aea-preview img { max-width: 100%; height: auto; }
.aea-wrap .aea-preview table { width: auto; border-collapse: collapse; }
.aea-wrap .aea-preview td, .aea-wrap .aea-preview th { border: 1px solid #ddd; padding: 4px 6px; }
.aea-wrap .aea-meta th { width: 130px; white-space: nowrap; background: #f7f9fb; }
.aea-wrap .aea-label { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; font-weight: 600; }
.aea-wrap .aea-draft { background: #eef4fb; color: #1f4e8c; }
.aea-wrap .aea-sent { background: #e7f6ec; color: #1e7e34; }
.aea-wrap .aea-failed { background: #fdeceb; color: #b42318; }
.aea-wrap .aea-box { border: 1px solid #dce2e8; border-radius: 6px; padding: 12px; background: #f8fafc; }
.aea-wrap .aea-actions .btn { margin-right: 6px; margin-bottom: 6px; }
.aea-wrap .aea-steps { margin: 8px 0 0 18px; padding: 0; }
.aea-wrap .aea-steps li { margin-bottom: 4px; }
.aea-wrap .aea-req-link { color: #1f4e8c; font-weight: 600; text-decoration: underline; cursor: pointer; }
.aea-wrap .aea-resume-status { font-size: 12px; line-height: 1.4; max-width: 190px; word-break: break-word; }
.aea-wrap .aea-modal { display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(15,23,42,.55); padding: 24px; overflow-y: auto; }
.aea-wrap .aea-modal.open { display: flex; align-items: flex-start; justify-content: center; }
.aea-wrap .aea-modal-box { background: #fff; border-radius: 8px; width: 100%; max-width: 820px; margin: 24px 0; box-shadow: 0 10px 40px rgba(0,0,0,.25); }
.aea-wrap .aea-modal-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 16px; border-bottom: 1px solid #e3e8ed; }
.aea-wrap .aea-modal-body { padding: 16px; max-height: 70vh; overflow-y: auto; overflow-wrap: break-word; }
.aea-wrap .aea-modal-close { background: none; border: 0; font-size: 24px; line-height: 1; cursor: pointer; color: #667085; }
.aea-wrap .aea-upload-btn { margin: 0 0 4px; cursor: pointer; }
.aea-wrap .btn.disabled { opacity: .5; pointer-events: none; }
</style>

<div class="col-sm-9 col-sm-offset-3 col-lg-10 col-lg-offset-2 main">
    <div class="aea-wrap">
        <div class="row">
            <ol class="breadcrumb">
                <li><a href="admin.php"><svg class="glyph stroked home"><use xlink:href="#stroked-home"></use></svg></a></li>
                <li class="active">Application Emails</li>
            </ol>
        </div>

        <h2>Application Emails</h2>
        <p class="muted">Each new application creates a draft email: To = consultant marketing email, CC = default CC group, BCC = SM who added the application. You can send with the Gmail API or with SMTP.</p>

        <div class="aea-nav">
            <a class="btn btn-default <?= $page === 'drafts' ? 'active' : '' ?>" href="admin.php?action=appemail&amp;page=drafts">Drafts</a>
            <a class="btn btn-default <?= $page === 'templates' ? 'active' : '' ?>" href="admin.php?action=appemail&amp;page=templates">Templates</a>
            <a class="btn btn-default <?= $page === 'ccgroups' ? 'active' : '' ?>" href="admin.php?action=appemail&amp;page=ccgroups">CC Groups</a>
            <a class="btn btn-default <?= $page === 'settings' ? 'active' : '' ?>" href="admin.php?action=appemail&amp;page=settings">Settings</a>
        </div>

        <?php if ($notice !== ''): ?><div class="alert alert-success"><?= aea_h($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-danger"><?= aea_h($error) ?></div><?php endif; ?>

        <?php if ($page === 'drafts'):
            $pageUrl = static function (int $p) use ($draftDate, $perPage): string {
                return 'admin.php?' . http_build_query(['action' => 'appemail', 'page' => 'drafts', 'date' => $draftDate, 'per_page' => $perPage, 'p' => $p]);
            };
            $todayUrl = 'admin.php?' . http_build_query(['action' => 'appemail', 'page' => 'drafts', 'date' => $todayDate, 'per_page' => $perPage]);
        ?>
            <div class="panel">
                <h4>Application Email Drafts</h4>
                <form method="get" action="admin.php" id="aeaFilterForm" style="display:flex; flex-wrap:wrap; gap:8px 12px; align-items:center; margin:0 0 12px;">
                    <input type="hidden" name="action" value="appemail">
                    <input type="hidden" name="page" value="drafts">
                    <label for="aea_date" style="margin:0; font-weight:600;">Application date</label>
                    <input type="date" name="date" id="aea_date" value="<?= aea_h($draftDate) ?>" onchange="this.form.submit()">
                    <label for="aea_per_page" style="margin:0; font-weight:600;">Show</label>
                    <select name="per_page" id="aea_per_page" onchange="this.form.submit()">
                        <?php foreach ($perPageOpts as $opt): ?>
                            <option value="<?= $opt ?>"<?= $perPage === $opt ? ' selected' : '' ?>><?= $opt ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="muted">rows at once</span>
                    <button type="submit" class="btn btn-default btn-sm">Show</button>
                    <?php if ($draftDate !== $todayDate): ?><a class="btn btn-default btn-sm" href="<?= aea_h($todayUrl) ?>">Today</a><?php endif; ?>
                    <span class="muted">Showing applications for <?= aea_h(date('m/d/Y', strtotime($draftDate))) ?>. Change the date to see older applications.</span>
                </form>
                <?php if (!$drafts): ?>
                    <p class="muted">No application email drafts for <?= aea_h(date('m/d/Y', strtotime($draftDate))) ?>.<?= $draftDate !== $todayDate ? ' <a href="' . aea_h($todayUrl) . '">Show today</a>' : '' ?></p>
                <?php else: ?>
                    <p class="muted"><?= $canSeeAll ? 'All application email drafts are shown with the email status.' : 'Your application email drafts are shown with the email status.' ?> Click a requirement title to preview it. Upload a resume directly from the list. Tick drafts to send, apply a template again or delete them. A draft needs an uploaded resume before it can be sent. Sent emails cannot be changed or deleted.</p>
                    <form method="post" action="admin.php?action=appemail&amp;page=drafts" id="aeaBulkForm">
                        <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                        <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:0 0 12px;">
                            <select name="template_id" id="aea_bulk_template" style="flex:0 1 320px;">
                                <?php foreach ($allActiveTemplates as $t): ?>
                                    <option value="<?= (int)$t['id'] ?>"><?= aea_h($t['name']) ?><?= (int)$t['is_default'] === 1 ? ' (default)' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="op" value="bulk_apply_template" class="btn btn-primary" onclick="return confirm('Apply this template to the selected drafts? Their subject and body will be overwritten.');">Apply Template to Selected</button>
                            <button type="submit" name="op" value="bulk_send" class="btn btn-success" onclick="return confirm('Send the selected emails now? Drafts without an uploaded resume are skipped.');">Send Email to Selected</button>
                            <button type="submit" name="op" value="bulk_delete" class="btn btn-danger" onclick="return confirm('Delete the selected drafts? This cannot be undone.');">Delete Selected</button>
                        </div>
                        <div class="scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th><input type="checkbox" id="aea_select_all" title="Select all drafts" aria-label="Select all drafts"></th>
                                        <th>SM Name</th>
                                        <th>Candidate Name</th>
                                        <th>Requirement</th>
                                        <th>To</th>
                                        <th>Client Email</th>
                                        <th>Resume</th>
                                        <th>Sent Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($drafts as $d):
                                    $status = (string)$d['status'];
                                    $cls = $status === 'sent' ? 'aea-sent' : ($status === 'failed' ? 'aea-failed' : 'aea-draft');
                                    $statusLabel = $status === 'sent' ? 'Sent' : ($status === 'failed' ? 'Failed' : 'Not sent');
                                    $cname = trim(($d['cfname'] ?? '') . ' ' . ($d['cmname'] ?? '') . ' ' . ($d['clname'] ?? ''));
                                    $selectable = $status !== 'sent' && aea_can_edit($user, $d);
                                    $rowAtts = $draftAtts[(int)$d['id']] ?? [];
                                    $attLinks = '';
                                    foreach ($rowAtts as $att) {
                                        $aid = (int)$att['id'];
                                        $attLinks .= '<div><a href="admin.php?action=appemail&amp;page=resume&amp;id=' . $aid . '" target="_blank" rel="noopener">' . aea_h($att['file_name']) . '</a> '
                                            . '<a href="admin.php?action=appemail&amp;page=resume&amp;id=' . $aid . '&amp;dl=1">Download</a></div>';
                                    }
                                ?>
                                    <tr>
                                        <td><?php if ($selectable): ?><input type="checkbox" name="draft_ids[]" value="<?= (int)$d['id'] ?>" class="aea-draft-check" aria-label="Select draft <?= (int)$d['id'] ?>"><?php endif; ?></td>
                                        <td><?= aea_h($d['sm_name'] ?? '') ?><?php if (!empty($d['creator_name']) && ($d['creator_name'] ?? '') !== ($d['sm_name'] ?? '')): ?><br><span class="muted">by <?= aea_h($d['creator_name']) ?></span><?php endif; ?></td>
                                        <td><?= aea_h($cname) ?></td>
                                        <td>
                                            <a href="#" class="aea-req-link" data-draft="<?= (int)$d['id'] ?>"><?= aea_h($d['job_title'] ?? 'Requirement') ?></a>
                                            <?php if (!empty($d['rlocation'])): ?><br><span class="muted"><?= aea_h($d['rlocation']) ?></span><?php endif; ?>
                                            <?php if (!empty($d['rduration'])): ?><span class="muted"> | <?= aea_h($d['rduration']) ?></span><?php endif; ?>
                                        </td>
                                        <td><?= aea_h($d['to_email'] ?? '') ?></td>
                                        <td>
                                            <?= aea_h($d['client_email'] ?? '') ?>
                                            <?php if (!empty($d['companyname'])): ?><br><span class="muted"><?= aea_h($d['companyname']) ?></span><?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($selectable): ?>
                                                <label class="btn btn-xs btn-default aea-upload-btn">Upload Resume<input type="file" class="aea-resume-input" data-draft="<?= (int)$d['id'] ?>" accept=".pdf,.doc,.docx,.rtf,.txt,.odt" style="display:none;"></label>
                                            <?php endif; ?>
                                            <div class="aea-resume-status muted" data-draft="<?= (int)$d['id'] ?>"><?= $attLinks !== '' ? '<div>Resume added:</div>' . $attLinks : 'No resume' ?></div>
                                        </td>
                                        <td class="aea-status-cell">
                                            <span class="aea-label <?= $cls ?>"><?= aea_h($statusLabel) ?></span>
                                            <?php if ($status === 'sent' && !empty($d['sent_at'])): ?><br><span class="muted"><?= aea_h(aea_local($d['sent_at'])) ?></span><?php endif; ?>
                                            <?php if ($status === 'failed' && !empty($d['last_error'])): ?><br><span class="muted" title="<?= aea_h($d['last_error']) ?>"><?= aea_h(substr($d['last_error'], 0, 80)) ?></span><?php endif; ?>
                                        </td>
                                        <td class="aea-action-cell">
                                            <a class="btn btn-xs btn-primary" href="admin.php?action=appemail&amp;page=edit&amp;id=<?= (int)$d['id'] ?>"><?= $status === 'sent' ? 'Open' : 'Edit' ?></a>
                                            <a class="btn btn-xs btn-default" href="admin.php?action=appemail&amp;page=review&amp;id=<?= (int)$d['id'] ?>">Review</a>
                                            <?php if ($selectable): ?><button type="button" class="btn btn-xs btn-success aea-send-btn" data-draft="<?= (int)$d['id'] ?>">Send</button><?php endif; ?>
                                            <?php if ($status === 'sent'): ?><button type="button" class="btn btn-xs btn-info aea-resend-btn" data-draft="<?= (int)$d['id'] ?>">Resend</button><?php endif; ?>
                                            <?php if ($selectable): ?><button type="button" class="btn btn-xs btn-danger aea-del-btn" data-draft="<?= (int)$d['id'] ?>">Delete</button><?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </form>
                    <?php if ($draftTotal > 0): ?>
                    <div class="aea-pager" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-top:12px;">
                        <span class="muted">Showing <?= $draftShownFrom ?>-<?= $draftShownTo ?> of <?= $draftTotal ?> draft<?= $draftTotal === 1 ? '' : 's' ?> (page <?= $listPage ?> of <?= $draftPages ?>)</span>
                        <span style="margin-left:auto; display:flex; flex-wrap:wrap; gap:4px; align-items:center;">
                            <?php if ($listPage > 1): ?>
                                <a class="btn btn-xs btn-default" href="<?= aea_h($pageUrl(1)) ?>">&laquo; First</a>
                                <a class="btn btn-xs btn-default" href="<?= aea_h($pageUrl($listPage - 1)) ?>">&lsaquo; Prev</a>
                            <?php else: ?>
                                <span class="btn btn-xs btn-default disabled">&laquo; First</span>
                                <span class="btn btn-xs btn-default disabled">&lsaquo; Prev</span>
                            <?php endif; ?>
                            <?php
                            $startP = max(1, $listPage - 2);
                            $endP = min($draftPages, $listPage + 2);
                            if ($startP > 1) {
                                echo '<a class="btn btn-xs btn-default" href="' . aea_h($pageUrl(1)) . '">1</a>';
                                if ($startP > 2) echo '<span class="muted">...</span>';
                            }
                            for ($pi = $startP; $pi <= $endP; $pi++) {
                                $cls = $pi === $listPage ? 'btn btn-xs btn-primary' : 'btn btn-xs btn-default';
                                echo '<a class="' . $cls . '" href="' . aea_h($pageUrl($pi)) . '">' . $pi . '</a>';
                            }
                            if ($endP < $draftPages) {
                                if ($endP < $draftPages - 1) echo '<span class="muted">...</span>';
                                echo '<a class="btn btn-xs btn-default" href="' . aea_h($pageUrl($draftPages)) . '">' . $draftPages . '</a>';
                            }
                            ?>
                            <?php if ($listPage < $draftPages): ?>
                                <a class="btn btn-xs btn-default" href="<?= aea_h($pageUrl($listPage + 1)) ?>">Next &rsaquo;</a>
                                <a class="btn btn-xs btn-default" href="<?= aea_h($pageUrl($draftPages)) ?>">Last &raquo;</a>
                            <?php else: ?>
                                <span class="btn btn-xs btn-default disabled">Next &rsaquo;</span>
                                <span class="btn btn-xs btn-default disabled">Last &raquo;</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php endif; ?>
                    <div class="aea-modal" id="aeaReqModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="aeaReqTitle">
                        <div class="aea-modal-box">
                            <div class="aea-modal-head">
                                <strong id="aeaReqTitle">Requirement</strong>
                                <button type="button" class="aea-modal-close" aria-label="Close">&times;</button>
                            </div>
                            <div class="aea-modal-body" id="aeaReqBody"></div>
                        </div>
                    </div>
                    <script>
                    (function(){
                        var csrf = <?= json_encode($csrf) ?>;
                        var all = document.getElementById('aea_select_all');
                        function boxes(){ return Array.prototype.slice.call(document.querySelectorAll('.aea-draft-check')); }
                        if (all) {
                            all.addEventListener('change', function(){ boxes().forEach(function(b){ b.checked = all.checked; }); });
                            document.addEventListener('change', function(e){
                                if (!e.target || !e.target.classList || !e.target.classList.contains('aea-draft-check')) return;
                                var list = boxes();
                                all.checked = list.length > 0 && list.every(function(b){ return b.checked; });
                            });
                        }
                        Array.prototype.slice.call(document.querySelectorAll('.aea-del-btn')).forEach(function(btn){
                            btn.addEventListener('click', function(){
                                var id = btn.getAttribute('data-draft');
                                if (!window.confirm('Delete this draft? This cannot be undone.')) return;
                                btn.disabled = true;
                                var fd = new FormData();
                                fd.append('csrf', csrf);
                                fd.append('op', 'ajax_delete_draft');
                                fd.append('draft_id', id);
                                fetch('admin.php?action=appemail&page=drafts', { method: 'POST', body: fd, credentials: 'same-origin' })
                                    .then(function(r){ return r.json(); })
                                    .then(function(res){
                                        if (!res || !res.ok) throw new Error((res && res.error) || 'Delete failed.');
                                        var row = btn.closest('tr');
                                        if (row && row.parentNode) row.parentNode.removeChild(row);
                                        var tbody = document.querySelector('.aea-wrap table tbody');
                                        if (tbody && !tbody.querySelector('tr')) {
                                            var box = tbody.closest('.scroll');
                                            if (box) {
                                                var p = document.createElement('p');
                                                p.className = 'muted';
                                                p.textContent = 'No drafts yet. Add an application to a requirement and the draft will appear here.';
                                                box.parentNode.replaceChild(p, box);
                                            }
                                        }
                                    })
                                    .catch(function(err){
                                        btn.disabled = false;
                                        alert('Delete failed: ' + err.message);
                                    });
                            });
                        });
                        Array.prototype.slice.call(document.querySelectorAll('.aea-send-btn')).forEach(function(btn){
                            btn.addEventListener('click', function(){
                                var id = btn.getAttribute('data-draft');
                                if (!window.confirm('Send this email now?')) return;
                                btn.disabled = true;
                                var fd = new FormData();
                                fd.append('csrf', csrf);
                                fd.append('op', 'ajax_send_draft');
                                fd.append('draft_id', id);
                                fetch('admin.php?action=appemail&page=drafts', { method: 'POST', body: fd, credentials: 'same-origin' })
                                    .then(function(r){ return r.json(); })
                                    .then(function(res){
                                        if (!res || !res.ok) throw new Error((res && res.error) || 'Send failed.');
                                        var row = btn.closest('tr');
                                        if (!row) return;
                                        var statusCell = row.querySelector('.aea-status-cell');
                                        if (statusCell) {
                                            statusCell.innerHTML = '';
                                            var lab = document.createElement('span');
                                            lab.className = 'aea-label aea-sent';
                                            lab.textContent = 'Sent';
                                            statusCell.appendChild(lab);
                                            if (res.sent_label) {
                                                statusCell.appendChild(document.createElement('br'));
                                                var when = document.createElement('span');
                                                when.className = 'muted';
                                                when.textContent = res.sent_label;
                                                statusCell.appendChild(when);
                                            }
                                        }
                                        var chk = row.querySelector('.aea-draft-check');
                                        if (chk && chk.parentNode) chk.parentNode.removeChild(chk);
                                        var up = row.querySelector('.aea-upload-btn');
                                        if (up && up.parentNode) up.parentNode.removeChild(up);
                                        var del = row.querySelector('.aea-del-btn');
                                        if (del && del.parentNode) del.parentNode.removeChild(del);
                                        if (btn.parentNode) btn.parentNode.removeChild(btn);
                                        var editLink = row.querySelector('.aea-action-cell a.btn-primary');
                                        if (editLink) editLink.textContent = 'Open';
                                    })
                                    .catch(function(err){
                                        btn.disabled = false;
                                        alert('Send failed: ' + err.message);
                                    });
                            });
                        });
                        Array.prototype.slice.call(document.querySelectorAll('.aea-resend-btn')).forEach(function(btn){
                            btn.addEventListener('click', function(){
                                var id = btn.getAttribute('data-draft');
                                if (!window.confirm('Send this email again with the same recipients, body and attachments?')) return;
                                btn.disabled = true;
                                var fd = new FormData();
                                fd.append('csrf', csrf);
                                fd.append('op', 'ajax_resend_draft');
                                fd.append('draft_id', id);
                                fetch('admin.php?action=appemail&page=drafts', { method: 'POST', body: fd, credentials: 'same-origin' })
                                    .then(function(r){ return r.json(); })
                                    .then(function(res){
                                        if (!res || !res.ok) throw new Error((res && res.error) || 'Resend failed.');
                                        var row = btn.closest('tr');
                                        if (row && res.sent_label) {
                                            var when = row.querySelector('.aea-status-cell .muted');
                                            if (when) when.textContent = res.sent_label;
                                        }
                                        alert('Email sent again.');
                                    })
                                    .catch(function(err){
                                        alert('Resend failed: ' + err.message);
                                    })
                                    .finally(function(){ btn.disabled = false; });
                            });
                        });
                        Array.prototype.slice.call(document.querySelectorAll('.aea-resume-input')).forEach(function(inp){
                            inp.addEventListener('change', function(){
                                var file = inp.files && inp.files[0];
                                if (!file) return;
                                var id = inp.getAttribute('data-draft');
                                var cell = document.querySelector('.aea-resume-status[data-draft="' + id + '"]');
                                if (cell) { cell.textContent = 'Uploading ' + file.name + '...'; cell.className = 'aea-resume-status muted'; cell.style.color = ''; }
                                var fd = new FormData();
                                fd.append('csrf', csrf);
                                fd.append('op', 'ajax_upload_resume');
                                fd.append('draft_id', id);
                                fd.append('resume_file', file);
                                fetch('admin.php?action=appemail&page=drafts', { method: 'POST', body: fd, credentials: 'same-origin' })
                                    .then(function(r){ return r.json(); })
                                    .then(function(res){
                                        if (!res || !res.ok) throw new Error((res && res.error) || 'Upload failed.');
                                        if (cell) {
                                            cell.innerHTML = '';
                                            cell.className = 'aea-resume-status';
                                            cell.style.color = '#1e7e34';
                                            var head = document.createElement('div');
                                            head.textContent = 'Resume added:';
                                            cell.appendChild(head);
                                            (res.atts || []).forEach(function(a){
                                                var line = document.createElement('div');
                                                var view = document.createElement('a');
                                                view.href = 'admin.php?action=appemail&page=resume&id=' + encodeURIComponent(a.id);
                                                view.target = '_blank';
                                                view.rel = 'noopener';
                                                view.textContent = a.name;
                                                line.appendChild(view);
                                                line.appendChild(document.createTextNode(' '));
                                                var dl = document.createElement('a');
                                                dl.href = 'admin.php?action=appemail&page=resume&id=' + encodeURIComponent(a.id) + '&dl=1';
                                                dl.textContent = 'Download';
                                                line.appendChild(dl);
                                                cell.appendChild(line);
                                            });
                                        }
                                    })
                                    .catch(function(err){
                                        if (cell) { cell.textContent = 'Upload failed: ' + err.message; cell.style.color = '#b42318'; }
                                        alert('Resume upload failed: ' + err.message);
                                    })
                                    .finally(function(){ inp.value = ''; });
                            });
                        });
                        var modal = document.getElementById('aeaReqModal');
                        var modalBody = document.getElementById('aeaReqBody');
                        var modalTitle = document.getElementById('aeaReqTitle');
                        if (modal) {
                            var openReq = function(id){
                                modal.classList.add('open');
                                modal.setAttribute('aria-hidden', 'false');
                                modalTitle.textContent = 'Requirement';
                                modalBody.innerHTML = '<p class="muted">Loading...</p>';
                                fetch('admin.php?action=appemail&page=req_preview&id=' + encodeURIComponent(id), { credentials: 'same-origin' })
                                    .then(function(r){ return r.json(); })
                                    .then(function(res){
                                        if (!res || !res.ok) throw new Error((res && res.error) || 'Could not load the requirement.');
                                        modalTitle.textContent = res.title || 'Requirement';
                                        modalBody.innerHTML = res.html || '';
                                    })
                                    .catch(function(err){
                                        modalBody.innerHTML = '';
                                        var p = document.createElement('p');
                                        p.className = 'muted';
                                        p.textContent = err.message;
                                        modalBody.appendChild(p);
                                    });
                            };
                            var closeReq = function(){
                                modal.classList.remove('open');
                                modal.setAttribute('aria-hidden', 'true');
                            };
                            Array.prototype.slice.call(document.querySelectorAll('.aea-req-link')).forEach(function(a){
                                a.addEventListener('click', function(e){ e.preventDefault(); openReq(a.getAttribute('data-draft')); });
                            });
                            var closeBtn = modal.querySelector('.aea-modal-close');
                            if (closeBtn) closeBtn.addEventListener('click', closeReq);
                            modal.addEventListener('click', function(e){ if (e.target === modal) closeReq(); });
                            document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && modal.classList.contains('open')) closeReq(); });
                        }
                    })();
                    </script>
                <?php endif; ?>
            </div>

        <?php elseif ($page === 'edit' && $draft):
            $draftId = (int)$draft['id'];
            $atts = aea_attachments($draftId);
            $consultantName = trim(($draft['cfname'] ?? '') . ' ' . ($draft['cmname'] ?? '') . ' ' . ($draft['clname'] ?? ''));
            [$smtpFromDisp, $smtpFromNameDisp] = aea_smtp_sender();
            $editMethod = aea_resolve_send_method($draft);
            $activeTokenEmails = [];
            foreach ($tokens as $t) { if ((int)$t['active'] === 1) $activeTokenEmails[strtolower($t['email'])] = $t; }
            $resumeRel = '';
            if (!empty($draft['consultant_resume']) && $draft['consultant_resume'] !== '0') {
                $resumeFile = basename((string)$draft['consultant_resume']);
                if (is_file(__DIR__ . '/consultants_data/resume/' . $resumeFile)) $resumeRel = $resumeFile;
            }
            $hasConsultantAtt = false;
            foreach ($atts as $a) { if ($a['source'] === 'consultant') $hasConsultantAtt = true; }
        ?>
            <div class="panel">
                <h4>Draft Email - <?= aea_h($draft['job_title'] ?? 'Requirement') ?></h4>
                <p class="muted">
                    Consultant: <strong><?= aea_h($consultantName) ?></strong>
                    &nbsp;|&nbsp; Location: <?= aea_h($draft['rlocation'] ?? '') ?>
                    &nbsp;|&nbsp; Duration: <?= aea_h($draft['rduration'] ?? '') ?>
                    &nbsp;|&nbsp; SM: <?= aea_h($draft['sm_name'] ?? '') ?>
                    <?php if (!empty($draft['rend_client'])): ?>&nbsp;|&nbsp; End Client: <?= aea_h($draft['rend_client']) ?><?php endif; ?>
                </p>

                <?php if ($draft['status'] === 'sent'): ?>
                    <div class="alert alert-success">This email was sent on <?= aea_h(aea_local($draft['sent_at'])) ?>.</div>
                    <a class="btn btn-primary" href="admin.php?action=appemail&amp;page=review&amp;id=<?= $draftId ?>">View Email</a>
                    <a class="btn btn-default" href="admin.php?action=appemail&amp;page=drafts">Back to Drafts</a>
                    <?php if ($atts): ?>
                    <form method="post" action="admin.php?action=appemail&amp;page=edit&amp;id=<?= $draftId ?>" style="display:inline-block;" onsubmit="return confirm('Send this email again with the same recipients, body and attachments?');">
                        <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                        <input type="hidden" name="draft_id" value="<?= $draftId ?>">
                        <input type="hidden" name="return_page" value="edit">
                        <button type="submit" name="op" value="confirm_resend" class="btn btn-info">Resend Email</button>
                    </form>
                    <?php else: ?>
                    <p class="muted" style="margin-top:8px;">This email has no resume attachment, so it cannot be sent again.</p>
                    <?php endif; ?>
                <?php else: ?>
                <form method="post" action="admin.php?action=appemail&amp;page=edit&amp;id=<?= $draftId ?>" enctype="multipart/form-data" id="aeaEditForm">
                    <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                    <input type="hidden" name="draft_id" value="<?= $draftId ?>">

                    <div class="aea-field">
                        <label for="aea_send_method">Send via</label>
                        <select name="send_method" id="aea_send_method">
                            <option value="gmail"<?= $editMethod === 'gmail' ? ' selected' : '' ?>>Gmail API (connected Gmail account)</option>
                            <option value="smtp"<?= $editMethod === 'smtp' ? ' selected' : '' ?>>SMTP (settings account)</option>
                        </select>
                        <span class="muted">Choose Gmail API to send from a connected Gmail account, or SMTP to send with the SMTP account in Settings<?= aea_smtp_configured() ? '' : ' (SMTP is not configured yet)' ?>.</span>
                    </div>

                    <div class="aea-box" id="aea_smtp_note" style="margin-bottom:12px; display:none;">
                        <strong>SMTP sender:</strong> <?= $smtpFromDisp !== '' ? aea_h($smtpFromDisp . ($smtpFromNameDisp !== '' ? ' (' . $smtpFromNameDisp . ')' : '')) : 'Not configured' ?>
                        <span class="muted">Change the SMTP account in <a href="admin.php?action=appemail&amp;page=settings">Settings</a>. To, CC, BCC, subject, body and attachments work the same way.</span>
                    </div>

                    <div class="aea-field" id="aea_from_wrap">
                        <label for="aea_from">From (connected Gmail account)</label>
                        <select name="from_email" id="aea_from">
                            <?php if (!$activeTokenEmails): ?>
                                <option value="<?= aea_h($draft['from_email'] ?? '') ?>"><?= ($draft['from_email'] ?? '') !== '' ? aea_h($draft['from_email'] . ' (not connected)') : 'No connected Gmail account - connect one in Settings' ?></option>
                            <?php else: ?>
                                <?php if (($draft['from_email'] ?? '') !== '' && !isset($activeTokenEmails[strtolower($draft['from_email'])])): ?>
                                    <option value="<?= aea_h($draft['from_email']) ?>" selected><?= aea_h($draft['from_email']) ?> (not connected)</option>
                                <?php endif; ?>
                                <?php foreach ($activeTokenEmails as $te):
                                    $label = $te['email'] . (!empty($te['owner_name']) ? ' (' . $te['owner_name'] . ')' : '');
                                    $sel = strtolower((string)$draft['from_email']) === strtolower((string)$te['email']) ? ' selected' : '';
                                ?>
                                    <option value="<?= aea_h($te['email']) ?>"<?= $sel ?>><?= aea_h($label) ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                        <span class="muted">Any connected Gmail account can be selected here, also one connected by another user. Manage connections in <a href="admin.php?action=appemail&amp;page=settings">Settings</a>.</span>
                    </div>

                    <div class="aea-field">
                        <label for="aea_to">To (any email address)</label>
                        <input type="text" name="to_email" id="aea_to" value="<?= aea_h($draft['to_email'] ?? '') ?>" placeholder="name@example.com">
                    </div>

                    <div class="aea-grid">
                        <div class="aea-field">
                            <label for="aea_cc_pick">CC group</label>
                            <select id="aea_cc_pick" onchange="var v=this.value; if(v!==''){document.getElementById('aea_cc').value=v;}">
                                <option value="">Choose a CC group to fill the CC field</option>
                                <?php foreach ($activeCcGroups as $g): ?>
                                    <option value="<?= aea_h($g['emails']) ?>"><?= aea_h($g['name']) ?><?= (int)$g['is_default'] === 1 ? ' (default)' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label for="aea_cc" style="margin-top:6px;">CC</label>
                            <input type="text" name="cc_emails" id="aea_cc" value="<?= aea_h($draft['cc_emails'] ?? '') ?>" placeholder="email1@example.com, email2@example.com">
                            <span class="muted">Pick a group or type emails, separate with commas. Manage groups in <a href="admin.php?action=appemail&amp;page=ccgroups">CC Groups</a>.</span>
                        </div>
                        <div class="aea-field">
                            <label for="aea_bcc">BCC (SM)</label>
                            <input type="text" name="bcc_emails" id="aea_bcc" value="<?= aea_h($draft['bcc_emails'] ?? '') ?>" placeholder="sm@example.com">
                        </div>
                    </div>

                    <div class="aea-field">
                        <label for="aea_template">Template</label>
                        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                            <select name="template_id" id="aea_template" style="flex:1 1 320px;">
                                <?php foreach ($allActiveTemplates as $t): ?>
                                    <option value="<?= (int)$t['id'] ?>"<?= (int)$draft['template_id'] === (int)$t['id'] ? ' selected' : '' ?>><?= aea_h($t['name']) ?><?= (int)$t['is_default'] === 1 ? ' (default)' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="op" value="apply_template" class="btn btn-default" onclick="return confirm('Replace the subject and body with this template? Your current subject and body will be overwritten.');">Apply Template</button>
                        </div>
                        <span class="muted">The signature is part of the template body. {{consultant_name}} shows the first name only. Placeholders: {{job_title}}, {{location}}, {{duration}}, {{job_type}}, {{job_description}}, {{end_client}}, {{end_client_line}}, {{req_id}}, {{consultant_name}}, {{consultant_email}}, {{sm_name}}, {{sm_email}}, {{client}}, {{skill}}, {{date}}.</span>
                    </div>

                    <div class="aea-field">
                        <label for="aea_subject">Subject</label>
                        <input type="text" name="subject" id="aea_subject" maxlength="255" value="<?= aea_h($draft['subject'] ?? '') ?>">
                    </div>

                    <div class="aea-field">
                        <label for="aea_body">Message</label>
                        <textarea class="ckeditor" name="body" id="aea_body" rows="16"><?= aea_h($draft['body'] ?? '') ?></textarea>
                        <span class="muted">When you paste a job description here, repeated job title and location lines, client names, duration, rate or salary, email or phone lines and symbol characters are removed. The whole email uses Arial 10.</span>
                    </div>

                    <div class="aea-field">
                        <label>Attachments</label>
                        <?php if ($atts): ?>
                            <div class="aea-box" style="margin-bottom:8px;">
                                <?php foreach ($atts as $a): ?>
                                    <div style="margin-bottom:4px;">
                                        <label style="display:inline; font-weight:400;">
                                            <input type="checkbox" name="remove_att[]" value="<?= (int)$a['id'] ?>"> Remove
                                        </label>
                                        &nbsp; <strong><?= aea_h($a['file_name']) ?></strong>
                                        <span class="muted">(<?= number_format(((int)$a['size_bytes']) / 1024, 1) ?> KB<?= $a['source'] === 'consultant' ? ', consultant resume' : '' ?>)</span>
                                        &nbsp; <a href="admin.php?action=appemail&amp;page=resume&amp;id=<?= (int)$a['id'] ?>" target="_blank" rel="noopener">View</a>
                                        &nbsp; <a href="admin.php?action=appemail&amp;page=resume&amp;id=<?= (int)$a['id'] ?>&amp;dl=1">Download</a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="muted">No attachment yet.</p>
                        <?php endif; ?>
                        <?php if ($resumeRel !== '' && !$hasConsultantAtt): ?>
                            <label style="display:block; font-weight:400; margin-bottom:6px;">
                                <input type="checkbox" name="attach_consultant_resume" value="1"> Attach consultant resume from file (<?= aea_h($resumeRel) ?>)
                            </label>
                        <?php endif; ?>
                        <label for="aea_resume" style="font-weight:600;">Add another resume (PDF, DOC, DOCX, RTF, TXT or ODT, max 15 MB)</label>
                        <input type="file" name="resume_file" id="aea_resume" accept=".pdf,.doc,.docx,.rtf,.txt,.odt">
                        <span class="muted">A resume attachment is required before the email can be sent.</span>
                    </div>

                    <div class="aea-actions">
                        <button type="submit" name="op" value="save" class="btn btn-default">Save Draft</button>
                        <button type="submit" name="op" value="review" class="btn btn-info">Save &amp; Review</button>
                        <button type="submit" name="op" value="send" class="btn btn-success" onclick="return confirm('Send this email now?');">Direct Send</button>
                        <a class="btn btn-default" href="admin.php?action=appemail&amp;page=drafts">Back to Drafts</a>
                    </div>
                </form>
                <form method="post" action="admin.php?action=appemail&amp;page=edit&amp;id=<?= $draftId ?>" style="margin-top:10px;" onsubmit="return confirm('Delete this draft?');">
                    <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                    <input type="hidden" name="draft_id" value="<?= $draftId ?>">
                    <button type="submit" name="op" value="draft_delete" class="btn btn-danger btn-xs">Delete Draft</button>
                </form>
                <?php endif; ?>
            </div>
            <script>
            (function(){
                var sel = document.getElementById('aea_send_method');
                var wrap = document.getElementById('aea_from_wrap');
                var note = document.getElementById('aea_smtp_note');
                if (!sel || !wrap) return;
                function sync(){
                    var smtp = sel.value === 'smtp';
                    wrap.style.display = smtp ? 'none' : '';
                    if (note) note.style.display = smtp ? '' : 'none';
                }
                sel.addEventListener('change', sync);
                sync();
            })();
            </script>

        <?php elseif ($page === 'review' && $draft):
            $draftId = (int)$draft['id'];
            $atts = aea_attachments($draftId);
            $consultantName = trim(($draft['cfname'] ?? '') . ' ' . ($draft['cmname'] ?? '') . ' ' . ($draft['clname'] ?? ''));
            $status = (string)$draft['status'];
            $cls = $status === 'sent' ? 'aea-sent' : ($status === 'failed' ? 'aea-failed' : 'aea-draft');
            $reviewMethod = aea_resolve_send_method($draft);
            if ($reviewMethod === 'smtp') { [$reviewFrom] = aea_smtp_sender(); } else { $reviewFrom = (string)($draft['from_email'] ?? ''); }
            $visibleIds = aea_visible_draft_ids($user, $canSeeAll);
            $pos = array_search($draftId, $visibleIds, true);
            $prevId = ($pos !== false && $pos > 0) ? $visibleIds[$pos - 1] : 0;
            $nextId = ($pos !== false && $pos < count($visibleIds) - 1) ? $visibleIds[$pos + 1] : 0;
            $posLabel = $pos !== false ? 'Email ' . ((int)$pos + 1) . ' of ' . count($visibleIds) : '';
        ?>
            <div class="panel">
                <h4>Review Email - <?= aea_h($draft['job_title'] ?? 'Requirement') ?>
                    <span class="aea-label <?= $cls ?>" style="margin-left:8px;"><?= aea_h(strtoupper($status)) ?></span>
                    <?php if ($posLabel !== ''): ?><span class="muted" style="font-weight:400; margin-left:8px;"><?= aea_h($posLabel) ?></span><?php endif; ?>
                </h4>
                <div class="aea-actions" style="margin:0 0 12px;">
                    <?php if ($prevId > 0): ?>
                        <a class="btn btn-default" href="admin.php?action=appemail&amp;page=review&amp;id=<?= $prevId ?>">&laquo; Previous</a>
                    <?php else: ?>
                        <span class="btn btn-default disabled" aria-disabled="true">&laquo; Previous</span>
                    <?php endif; ?>
                    <?php if ($nextId > 0): ?>
                        <a class="btn btn-primary" href="admin.php?action=appemail&amp;page=review&amp;id=<?= $nextId ?>">Next &raquo;</a>
                    <?php else: ?>
                        <span class="btn btn-default disabled" aria-disabled="true">Next &raquo;</span>
                    <?php endif; ?>
                    <a class="btn btn-default" href="admin.php?action=appemail&amp;page=drafts">Back to Drafts</a>
                </div>
                <?php if ($status === 'sent'): ?>
                    <div class="alert alert-success">Sent on <?= aea_h(aea_local($draft['sent_at'])) ?><?= !empty($draft['gmail_message_id']) ? ' (Message ID: ' . aea_h($draft['gmail_message_id']) . ')' : '' ?>.</div>
                <?php elseif ($status === 'failed' && !empty($draft['last_error'])): ?>
                    <div class="alert alert-danger">Last send failed: <?= aea_h($draft['last_error']) ?></div>
                <?php endif; ?>

                <div class="scroll">
                    <table class="aea-meta">
                        <tr><th>Send via</th><td><?= $reviewMethod === 'smtp' ? 'SMTP' : 'Gmail API' ?></td></tr>
                        <tr><th>From</th><td><?= aea_h($reviewFrom) ?></td></tr>
                        <tr><th>To</th><td><?= aea_h($draft['to_email'] ?? '') ?></td></tr>
                        <tr><th>CC</th><td><?= aea_h($draft['cc_emails'] ?? '') ?></td></tr>
                        <tr><th>BCC</th><td><?= aea_h($draft['bcc_emails'] ?? '') ?></td></tr>
                        <tr><th>Subject</th><td><?= aea_h($draft['subject'] ?? '') ?></td></tr>
                        <tr><th>Consultant</th><td><?= aea_h($consultantName) ?></td></tr>
                        <tr><th>SM</th><td><?= aea_h($draft['sm_name'] ?? '') ?></td></tr>
                        <tr><th>Client Email</th><td><?= aea_h(trim((string)($draft['client_email'] ?? '') . (!empty($draft['companyname']) ? ' (' . $draft['companyname'] . ')' : ''))) ?></td></tr>
                        <tr><th>Attachments</th><td>
                            <?php if ($atts): ?>
                                <?php foreach ($atts as $a): ?>
                                    <div><?= aea_h($a['file_name']) ?> <span class="muted">(<?= number_format(((int)$a['size_bytes']) / 1024, 1) ?> KB)</span>
                                        &nbsp; <a href="admin.php?action=appemail&amp;page=resume&amp;id=<?= (int)$a['id'] ?>" target="_blank" rel="noopener">View</a>
                                        &nbsp; <a href="admin.php?action=appemail&amp;page=resume&amp;id=<?= (int)$a['id'] ?>&amp;dl=1">Download</a></div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="muted">No attachment</span>
                            <?php endif; ?>
                        </td></tr>
                    </table>
                </div>

                <h4 style="margin-top:18px;">Message Preview</h4>
                <div class="aea-preview"><?= $draft['body'] ?? '' ?></div>

                <div class="aea-actions" style="margin-top:16px;">
                    <?php if ($status === 'sent'): ?>
                        <?php if ($atts): ?>
                        <form method="post" action="admin.php?action=appemail&amp;page=review&amp;id=<?= $draftId ?>" style="display:inline-block;" onsubmit="return confirm('Send this email again with the same recipients, body and attachments?');">
                            <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                            <input type="hidden" name="draft_id" value="<?= $draftId ?>">
                            <button type="submit" name="op" value="confirm_resend" class="btn btn-info">Resend Email</button>
                        </form>
                        <?php else: ?>
                        <div class="alert alert-warning">This email has no resume attachment, so it cannot be sent again.</div>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if (!$atts): ?>
                        <div class="alert alert-warning">Upload a resume before sending this email. No email is sent without a resume. <a href="admin.php?action=appemail&amp;page=edit&amp;id=<?= $draftId ?>">Go to Edit</a></div>
                        <?php else: ?>
                        <form method="post" action="admin.php?action=appemail&amp;page=review&amp;id=<?= $draftId ?>" style="display:inline-block;" onsubmit="return confirm('Send this email now via <?= $reviewMethod === 'smtp' ? 'SMTP' : 'Gmail API' ?> from <?= aea_h($reviewFrom) ?>?');">
                            <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                            <input type="hidden" name="draft_id" value="<?= $draftId ?>">
                            <button type="submit" name="op" value="confirm_send" class="btn btn-success">Send Email</button>
                        </form>
                        <?php endif; ?>
                        <a class="btn btn-primary" href="admin.php?action=appemail&amp;page=edit&amp;id=<?= $draftId ?>">Back to Edit</a>
                    <?php endif; ?>
                </div>
                <div class="aea-actions" style="margin-top:10px;">
                    <?php if ($prevId > 0): ?>
                        <a class="btn btn-default" href="admin.php?action=appemail&amp;page=review&amp;id=<?= $prevId ?>">&laquo; Previous</a>
                    <?php endif; ?>
                    <?php if ($nextId > 0): ?>
                        <a class="btn btn-primary" href="admin.php?action=appemail&amp;page=review&amp;id=<?= $nextId ?>">Next &raquo;</a>
                    <?php endif; ?>
                    <a class="btn btn-default" href="admin.php?action=appemail&amp;page=drafts">Back to Drafts</a>
                </div>
            </div>

        <?php elseif ($page === 'templates'):
            $editTemplateId = (int)($_GET['edit'] ?? 0);
            $editing = null;
            foreach ($templates as $t) { if ((int)$t['id'] === $editTemplateId) $editing = $t; }
        ?>
            <?php if ($isAdmin): ?>
            <div class="panel">
                <h4><?= $editing ? 'Edit Template' : 'Create Template' ?></h4>
                <p class="muted">The template body includes the signature. Use the placeholders below; leave a blank line between paragraphs. If an end client name is present, {{end_client_line}} becomes "End Client: Name"; otherwise it is empty.</p>
                <p class="muted"><strong>Placeholders:</strong> {{req_id}}, {{job_title}}, {{location}}, {{duration}}, {{job_type}}, {{job_description}}, {{end_client}}, {{end_client_line}}, {{client}}, {{skill}}, {{consultant_name}} (first name only), {{consultant_email}}, {{sm_name}}, {{sm_email}}, {{date}}</p>
                <form method="post" action="admin.php?action=appemail&amp;page=templates">
                    <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                    <input type="hidden" name="op" value="template_save">
                    <input type="hidden" name="template_id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
                    <div class="aea-grid">
                        <div class="aea-field">
                            <label for="aea_tpl_name">Template name</label>
                            <input type="text" id="aea_tpl_name" name="name" maxlength="150" required value="<?= aea_h($editing['name'] ?? '') ?>">
                        </div>
                        <div class="aea-field">
                            <label for="aea_tpl_subject">Subject</label>
                            <input type="text" id="aea_tpl_subject" name="subject" maxlength="255" required value="<?= aea_h($editing['subject'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="aea-field">
                        <label for="aea_tpl_body">Body (HTML, includes signature)</label>
                        <textarea class="ckeditor" name="body" id="aea_tpl_body" rows="15"><?= aea_h($editing['body'] ?? '') ?></textarea>
                    </div>
                    <div class="aea-grid">
                        <div class="aea-field">
                            <label for="aea_tpl_to">Default To</label>
                            <input type="text" id="aea_tpl_to" name="default_to" value="<?= aea_h($editing['default_to'] ?? '') ?>" placeholder="name@example.com">
                            <span class="muted">Used as To for new drafts from this template. Leave blank to use the consultant marketing email. You can use a placeholder such as {{sm_email}}.</span>
                        </div>
                        <div class="aea-field">
                            <label for="aea_tpl_cc">Default CC</label>
                            <input type="text" id="aea_tpl_cc" name="default_cc" value="<?= aea_h($editing['default_cc'] ?? '') ?>" placeholder="email1@example.com, email2@example.com">
                            <span class="muted">Separate emails with commas. You can use placeholders such as {{sm_email}} or {{consultant_email}}. Leave blank to use the default CC group.</span>
                        </div>
                        <div class="aea-field">
                            <label for="aea_tpl_bcc">Default BCC</label>
                            <input type="text" id="aea_tpl_bcc" name="default_bcc" value="<?= aea_h($editing['default_bcc'] ?? '') ?>" placeholder="email@example.com">
                            <span class="muted">Separate emails with commas. You can use placeholders such as {{sm_email}} or {{consultant_email}}. Added to BCC for new drafts from this template. The SM email is always added to BCC.</span>
                        </div>
                    </div>
                    <div class="aea-field">
                        <label style="display:inline; font-weight:400;"><input type="checkbox" name="is_default" value="1" <?= !empty($editing['is_default']) ? 'checked' : '' ?>> Default template for new drafts</label>
                        &nbsp;&nbsp;
                        <label style="display:inline; font-weight:400;"><input type="checkbox" name="active" value="1" <?= (!$editing || (int)$editing['active'] === 1) ? 'checked' : '' ?>> Active</label>
                    </div>
                    <button type="submit" class="btn btn-primary">Save Template</button>
                    <?php if ($editing): ?><a class="btn btn-default" href="admin.php?action=appemail&amp;page=templates">Cancel Edit</a><?php endif; ?>
                </form>
            </div>
            <?php endif; ?>

            <div class="panel">
                <h4>Message Templates</h4>
                <?php if (!$templates): ?>
                    <p class="muted">No templates yet.</p>
                <?php else: ?>
                    <div class="scroll">
                        <table>
                            <thead><tr><th>Name</th><th>Subject</th><th>Default To</th><th>Default CC</th><th>Default BCC</th><th>Default</th><th>Active</th><?php if ($isAdmin): ?><th>Action</th><?php endif; ?></tr></thead>
                            <tbody>
                            <?php foreach ($templates as $t): ?>
                                <tr>
                                    <td><?= aea_h($t['name']) ?></td>
                                    <td><?= aea_h($t['subject']) ?></td>
                                    <td><?= aea_h($t['default_to'] ?? '') ?></td>
                                    <td><?= aea_h($t['default_cc'] ?? '') ?></td>
                                    <td><?= aea_h($t['default_bcc'] ?? '') ?></td>
                                    <td><?= (int)$t['is_default'] === 1 ? 'Yes' : '' ?></td>
                                    <td><?= (int)$t['active'] === 1 ? 'Yes' : 'No' ?></td>
                                    <?php if ($isAdmin): ?>
                                    <td>
                                        <a class="btn btn-xs btn-primary" href="admin.php?action=appemail&amp;page=templates&amp;edit=<?= (int)$t['id'] ?>">Edit</a>
                                        <?php if ((int)$t['is_default'] !== 1): ?>
                                        <form method="post" action="admin.php?action=appemail&amp;page=templates" style="display:inline-block;" onsubmit="return confirm('Delete this template?');">
                                            <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                                            <input type="hidden" name="op" value="template_delete">
                                            <input type="hidden" name="template_id" value="<?= (int)$t['id'] ?>">
                                            <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <?php if (!$isAdmin): ?><p class="muted">Only administrators can change templates.</p><?php endif; ?>
            </div>

        <?php elseif ($page === 'ccgroups'):
            $editGroupId = (int)($_GET['edit'] ?? 0);
            $editingGroup = null;
            foreach ($allCcGroups as $g) { if ((int)$g['id'] === $editGroupId) $editingGroup = $g; }
        ?>
            <?php if ($isAdmin): ?>
            <div class="panel">
                <h4><?= $editingGroup ? 'Edit CC Group' : 'Create CC Group' ?></h4>
                <p class="muted">A CC group is a named list of email addresses. New application drafts add the default group to CC. You can also pick any group on the draft edit page.</p>
                <form method="post" action="admin.php?action=appemail&amp;page=ccgroups">
                    <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                    <input type="hidden" name="op" value="cc_group_save">
                    <input type="hidden" name="group_id" value="<?= $editingGroup ? (int)$editingGroup['id'] : 0 ?>">
                    <div class="aea-field">
                        <label for="aea_group_name">Group name</label>
                        <input type="text" id="aea_group_name" name="name" maxlength="150" required value="<?= aea_h($editingGroup['name'] ?? '') ?>">
                    </div>
                    <div class="aea-field">
                        <label for="aea_group_emails">Email addresses</label>
                        <textarea id="aea_group_emails" name="emails" rows="3" required placeholder="email1@example.com, email2@example.com"><?= aea_h($editingGroup['emails'] ?? '') ?></textarea>
                        <span class="muted">Separate emails with commas, semicolons or new lines.</span>
                    </div>
                    <div class="aea-field">
                        <label style="display:inline; font-weight:400;"><input type="checkbox" name="is_default" value="1" <?= !empty($editingGroup['is_default']) ? 'checked' : '' ?>> Default CC group for new drafts</label>
                        &nbsp;&nbsp;
                        <label style="display:inline; font-weight:400;"><input type="checkbox" name="active" value="1" <?= (!$editingGroup || (int)$editingGroup['active'] === 1) ? 'checked' : '' ?>> Active</label>
                    </div>
                    <button type="submit" class="btn btn-primary">Save CC Group</button>
                    <?php if ($editingGroup): ?><a class="btn btn-default" href="admin.php?action=appemail&amp;page=ccgroups">Cancel Edit</a><?php endif; ?>
                </form>
            </div>
            <?php endif; ?>

            <div class="panel">
                <h4>CC Groups</h4>
                <?php if (!$allCcGroups): ?>
                    <p class="muted">No CC groups yet.<?= $isAdmin ? ' Create the first group above.' : ' Ask an administrator to create CC groups.' ?></p>
                <?php else: ?>
                    <div class="scroll">
                        <table>
                            <thead><tr><th>Name</th><th>Email Addresses</th><th>Default</th><th>Active</th><?php if ($isAdmin): ?><th>Action</th><?php endif; ?></tr></thead>
                            <tbody>
                            <?php foreach ($allCcGroups as $g): ?>
                                <tr>
                                    <td><?= aea_h($g['name']) ?></td>
                                    <td><?= aea_h($g['emails']) ?></td>
                                    <td><?= (int)$g['is_default'] === 1 ? 'Yes' : '' ?></td>
                                    <td><?= (int)$g['active'] === 1 ? 'Yes' : 'No' ?></td>
                                    <?php if ($isAdmin): ?>
                                    <td>
                                        <a class="btn btn-xs btn-primary" href="admin.php?action=appemail&amp;page=ccgroups&amp;edit=<?= (int)$g['id'] ?>">Edit</a>
                                        <form method="post" action="admin.php?action=appemail&amp;page=ccgroups" style="display:inline-block;">
                                            <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                                            <input type="hidden" name="op" value="cc_group_toggle">
                                            <input type="hidden" name="group_id" value="<?= (int)$g['id'] ?>">
                                            <button type="submit" class="btn btn-xs btn-default"><?= (int)$g['active'] === 1 ? 'Disable' : 'Enable' ?></button>
                                        </form>
                                        <form method="post" action="admin.php?action=appemail&amp;page=ccgroups" style="display:inline-block;" onsubmit="return confirm('Delete this CC group?');">
                                            <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                                            <input type="hidden" name="op" value="cc_group_delete">
                                            <input type="hidden" name="group_id" value="<?= (int)$g['id'] ?>">
                                            <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                                        </form>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <?php if (!$isAdmin): ?><p class="muted">Only administrators can change CC groups.</p><?php endif; ?>
            </div>

        <?php elseif ($page === 'settings'):
            $secretSaved = trim((string)($settings['google_client_secret_enc'] ?? '')) !== '';
            $smtpSecretSaved = trim((string)($settings['smtp_password_enc'] ?? '')) !== '';
            $redirectUri = aea_redirect_uri();
        $activeCcGroupId = (int)($settings['default_cc_group_id'] ?? 0);
        $defaultSendMethod = (($settings['default_send_method'] ?? 'gmail') === 'smtp') ? 'smtp' : 'gmail';
        ?>
            <div class="panel">
                <h4>Gmail Connections (OAuth)</h4>
                <p class="muted">Connect a Gmail account to send from it. The access token and refresh token are stored encrypted with the Gmail address and the user who connected it. The refresh token keeps the connection active; if it is revoked or expires, reconnect here.</p>
                <?php if (!aea_oauth_configured()): ?>
                    <div class="alert alert-warning">Google OAuth is not configured yet.<?= $isAdmin ? ' Save the Client ID and Client Secret below first.' : ' Ask an administrator to save the Google OAuth Client ID and Client Secret in Settings.' ?></div>
                <?php endif; ?>
                <p>
                    <a class="btn btn-primary" href="admin.php?action=appemail&amp;page=oauth_connect">Connect Gmail</a>
                </p>
                <?php if (!$tokens): ?>
                    <p class="muted">No Gmail account is connected yet.</p>
                <?php else: ?>
                    <div class="scroll">
                        <table>
                            <thead><tr><th>Gmail Address</th><th>Connected By</th><th>Status</th><th>Token Updated</th><?php if ($isAdmin): ?><th>Action</th><?php endif; ?></tr></thead>
                            <tbody>
                            <?php foreach ($tokens as $t):
                                $expired = !empty($t['expires_at']) && strtotime($t['expires_at'] . ' UTC') < time();
                                $hasRefresh = !empty($t['refresh_token_enc']);
                            ?>
                                <tr>
                                    <td><?= aea_h($t['email']) ?></td>
                                    <td><?= aea_h($t['owner_name'] ?? '') ?></td>
                                    <td>
                                        <?php if ((int)$t['active'] === 1): ?>
                                            <span class="aea-label aea-sent">ACTIVE</span>
                                        <?php else: ?>
                                            <span class="aea-label aea-failed">INACTIVE</span>
                                        <?php endif; ?>
                                        <?php if (!$hasRefresh): ?><br><span class="muted">No refresh token - reconnect to get one</span><?php endif; ?>
                                        <?php if ($expired && (int)$t['active'] === 1): ?><br><span class="muted">Access token expired; it will refresh on send</span><?php endif; ?>
                                    </td>
                                    <td><?= aea_h(aea_local($t['updated_at'])) ?></td>
                                    <?php if ($isAdmin): ?>
                                    <td>
                                        <form method="post" action="admin.php?action=appemail&amp;page=settings" style="display:inline-block;">
                                            <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                                            <input type="hidden" name="op" value="token_toggle">
                                            <input type="hidden" name="token_id" value="<?= (int)$t['id'] ?>">
                                            <button type="submit" class="btn btn-xs btn-default"><?= (int)$t['active'] === 1 ? 'Disable' : 'Enable' ?></button>
                                        </form>
                                        <form method="post" action="admin.php?action=appemail&amp;page=settings" style="display:inline-block;" onsubmit="return confirm('Remove this Gmail connection? Stored tokens will be deleted.');">
                                            <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                                            <input type="hidden" name="op" value="token_delete">
                                            <input type="hidden" name="token_id" value="<?= (int)$t['id'] ?>">
                                            <button type="submit" class="btn btn-xs btn-danger">Remove</button>
                                        </form>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($isAdmin): ?>
            <div class="panel">
                <h4>Module Settings</h4>
                <form method="post" action="admin.php?action=appemail&amp;page=settings">
                    <input type="hidden" name="csrf" value="<?= aea_h($csrf) ?>">
                    <input type="hidden" name="op" value="settings_save">

                    <div class="aea-field">
                        <label for="aea_default_cc_group">Default CC group</label>
                        <select id="aea_default_cc_group" name="default_cc_group_id">
                            <option value="0">No default CC group</option>
                            <?php foreach ($activeCcGroups as $g): ?>
                                <option value="<?= (int)$g['id'] ?>"<?= $activeCcGroupId === (int)$g['id'] ? ' selected' : '' ?>><?= aea_h($g['name'] . ' - ' . $g['emails']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="muted">Manage groups under <a href="admin.php?action=appemail&amp;page=ccgroups">CC Groups</a>. This group is added to CC on every new application email draft.</span>
                    </div>

                    <div class="aea-field">
                        <label for="aea_default_tpl">Default template</label>
                        <select id="aea_default_tpl" name="default_template_id">
                            <option value="0">First active template</option>
                            <?php foreach ($allActiveTemplates as $t): ?>
                                <option value="<?= (int)$t['id'] ?>"<?= (int)($settings['default_template_id'] ?? 0) === (int)$t['id'] ? ' selected' : '' ?>><?= aea_h($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="aea-field">
                        <label for="aea_default_send_method">Default send method for new drafts</label>
                        <select id="aea_default_send_method" name="default_send_method">
                            <option value="gmail"<?= $defaultSendMethod === 'gmail' ? ' selected' : '' ?>>Gmail API</option>
                            <option value="smtp"<?= $defaultSendMethod === 'smtp' ? ' selected' : '' ?>>SMTP</option>
                        </select>
                        <span class="muted">Each draft can still choose Gmail API or SMTP before sending.</span>
                    </div>

                    <h4 style="margin-top:20px;">Google OAuth (Gmail API)</h4>
                    <ol class="aea-steps muted">
                        <li>Open Google Cloud Console, create a project and enable the <strong>Gmail API</strong>.</li>
                        <li>Configure the OAuth consent screen (External or Internal) and add the people who will connect Gmail as test users if the app is in testing.</li>
                        <li>Create an OAuth Client ID of type <strong>Web application</strong> and add this Authorized redirect URI:</li>
                    </ol>
                    <div class="aea-field" style="margin-top:8px;">
                        <label for="aea_redirect_uri">Authorized redirect URI (add this exact URL in Google Cloud)</label>
                        <input type="text" id="aea_redirect_uri" readonly value="<?= aea_h($redirectUri) ?>" onclick="this.select();" style="background:#f1f5f9;">
                        <span class="muted">It must match the URL in Google Cloud exactly. Use HTTPS on the live site.</span>
                    </div>

                    <div class="aea-grid">
                        <div class="aea-field">
                            <label for="aea_client_id">Google Client ID</label>
                            <input type="text" id="aea_client_id" name="google_client_id" maxlength="255" value="<?= aea_h($settings['google_client_id'] ?? '') ?>" placeholder="123456-abc.apps.googleusercontent.com">
                        </div>
                        <div class="aea-field">
                            <label for="aea_client_secret">Google Client Secret</label>
                            <input type="password" id="aea_client_secret" name="google_client_secret" autocomplete="new-password" placeholder="<?= $secretSaved ? 'Saved - leave blank to keep' : 'Enter Client Secret' ?>">
                            <?php if ($secretSaved): ?>
                                <label style="display:inline; font-weight:400; margin-top:4px;"><input type="checkbox" name="clear_google_secret" value="1"> Remove saved Client Secret</label>
                            <?php endif; ?>
                        </div>
                    </div>

                    <h4 style="margin-top:20px;">SMTP Settings</h4>
                    <p class="muted">Send email through your SMTP server. Select SMTP on a draft, or set it as the default method above. For Gmail SMTP use an App Password.</p>
                    <div class="aea-grid">
                        <div class="aea-field">
                            <label for="aea_smtp_host">SMTP server</label>
                            <input type="text" id="aea_smtp_host" name="smtp_host" maxlength="150" value="<?= aea_h($settings['smtp_host'] ?? '') ?>" placeholder="smtp.gmail.com">
                        </div>
                        <div class="aea-field">
                            <label for="aea_smtp_port">Port</label>
                            <input type="number" id="aea_smtp_port" name="smtp_port" min="1" max="65535" value="<?= (int)($settings['smtp_port'] ?? 587) ?>">
                        </div>
                    </div>
                    <div class="aea-grid">
                        <div class="aea-field">
                            <label for="aea_smtp_secure">Security</label>
                            <select id="aea_smtp_secure" name="smtp_secure">
                                <option value="tls"<?= ($settings['smtp_secure'] ?? 'tls') === 'tls' ? ' selected' : '' ?>>STARTTLS (port 587)</option>
                                <option value="ssl"<?= ($settings['smtp_secure'] ?? '') === 'ssl' ? ' selected' : '' ?>>SSL/TLS (port 465)</option>
                                <option value="none"<?= ($settings['smtp_secure'] ?? '') === 'none' ? ' selected' : '' ?>>None</option>
                            </select>
                        </div>
                        <div class="aea-field">
                            <label for="aea_smtp_username">SMTP username</label>
                            <input type="text" id="aea_smtp_username" name="smtp_username" autocomplete="off" maxlength="254" value="<?= aea_h($settings['smtp_username'] ?? '') ?>" placeholder="user@example.com">
                        </div>
                    </div>
                    <div class="aea-grid">
                        <div class="aea-field">
                            <label for="aea_smtp_password">SMTP password</label>
                            <input type="password" id="aea_smtp_password" name="smtp_password" autocomplete="new-password" placeholder="<?= $smtpSecretSaved ? 'Saved - leave blank to keep' : 'Enter SMTP password' ?>">
                            <?php if ($smtpSecretSaved): ?>
                                <label style="display:inline; font-weight:400; margin-top:4px;"><input type="checkbox" name="clear_smtp_password" value="1"> Remove saved SMTP password</label>
                            <?php endif; ?>
                        </div>
                        <div class="aea-field">
                            <label for="aea_smtp_from_email">From email</label>
                            <input type="email" id="aea_smtp_from_email" name="smtp_from_email" maxlength="254" value="<?= aea_h($settings['smtp_from_email'] ?? '') ?>" placeholder="same as username">
                        </div>
                    </div>
                    <div class="aea-field">
                        <label for="aea_smtp_from_name">From name</label>
                        <input type="text" id="aea_smtp_from_name" name="smtp_from_name" maxlength="150" value="<?= aea_h($settings['smtp_from_name'] ?? '') ?>" placeholder="Metahorizon">
                    </div>

                    <button type="submit" class="btn btn-primary">Save Settings</button>
                </form>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php if ($page === 'edit' && $draft): ?>
<script>
(function () {
  'use strict';
  var values = <?= json_encode(array_values(array_filter([(string)($draft['job_title'] ?? ''), (string)($draft['rlocation'] ?? ''), (string)($draft['rduration'] ?? '')], static function ($v) { return trim($v) !== ''; })), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var normKey = function (s) { return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim(); };
  var valueSet = {};
  values.forEach(function (v) { var k = normKey(v); if (k.length > 1) valueSet[k] = true; });
  var META_RE = /^(?:job\s*title|position\s*title|position|role|title|job\s*location|work\s*location|location(?:\s*(?:type|details|\(s\)))?|onsite\s*location|city|worksite|duration|contract\s*(?:duration|length|term|period)|length\s*of\s*(?:contract|assignment|engagement)|engagement\s*(?:duration|term|length)|assignment\s*(?:duration|length)|project\s*duration|job\s*type|employment\s*type|engagement\s*type|position\s*type|contract\s*type|end\s*client|client\s*name)\s*[:：\-–—]\s*(.*)$/i;
  function isValueLine(s) { return !!valueSet[normKey(s)]; }
  function cleanLines(lines) {
    var out = [], skip = false;
    for (var i = 0; i < lines.length; i++) {
      var line = String(lines[i] || '').replace(/[\u00a0\u200b]/g, ' ').replace(/[ \t]+/g, ' ').trim();
      if (skip) { if (line === '') continue; skip = false; continue; }
      if (line === '') { if (out.length && out[out.length - 1] !== '') out.push(''); continue; }
      var m = line.match(META_RE);
      if (m) { if (m[1] === '') skip = true; continue; }
      if (/^(?:job\s*)?description\s*[:：\-–—]?\s*$/i.test(line)) continue;
      var p = line.match(/^(?:job\s*)?description\s*[:：\-–—]\s*(.+)$/i);
      if (p) line = p[1].trim();
      if (isValueLine(line)) continue;
      if (/^[\-–—_=*]{3,}$/.test(line)) continue;
      out.push(line);
    }
    while (out.length && out[out.length - 1] === '') out.pop();
    return out.join('\n');
  }
  function cleanText(t) { return cleanLines(String(t || '').replace(/\r\n?/g, '\n').split('\n')); }
  function cleanHtml(html) {
    var d = document.createElement('div');
    d.innerHTML = html;
    var blocks = d.querySelectorAll('p,div,h1,h2,h3,h4,h5,h6,li');
    var list = Array.prototype.slice.call(blocks).filter(function (el) {
      return !el.querySelector('p,div,h1,h2,h3,h4,h5,h6,li');
    });
    var skip = false;
    list.forEach(function (el) {
      var txt = String(el.textContent || '').replace(/[\u00a0\u200b\s]+/g, ' ').trim();
      if (txt === '') return;
      if (skip) { skip = false; el.parentNode.removeChild(el); return; }
      var m = txt.match(META_RE);
      if (m) { if (m[1] === '') skip = true; el.parentNode.removeChild(el); return; }
      if (/^(?:job\s*)?description\s*[:：\-–—]?\s*$/i.test(txt)) { el.parentNode.removeChild(el); return; }
      var p = txt.match(/^(?:job\s*)?description\s*[:：\-–—]\s*(.+)$/i);
      if (p) { el.textContent = p[1].trim(); return; }
      if (isValueLine(txt)) { el.parentNode.removeChild(el); return; }
    });
    return d.innerHTML;
  }
  var ta = document.getElementById('aea_body');
  if (ta) {
    ta.addEventListener('paste', function (e) {
      var cd = e.clipboardData || window.clipboardData;
      if (!cd) return;
      var text = cd.getData('text/plain') || '';
      if (!text) return;
      var cleaned = cleanText(text);
      if (cleaned === '') { e.preventDefault(); return; }
      if (cleaned === text.replace(/\r\n?/g, '\n').trim()) return;
      e.preventDefault();
      var start = ta.selectionStart, end = ta.selectionEnd;
      if (typeof start === 'number') {
        ta.value = ta.value.slice(0, start) + cleaned + ta.value.slice(end);
        ta.selectionStart = ta.selectionEnd = start + cleaned.length;
      } else {
        document.execCommand('insertText', false, cleaned);
      }
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    });
  }
  function hookEditor(ed) {
    if (!ed || ed.__aeaPasteClean) return;
    ed.__aeaPasteClean = true;
    ed.on('paste', function (ev) {
      var data = ev.data || {};
      if (!data.dataValue) return;
      if (data.type === 'html') data.dataValue = cleanHtml(data.dataValue);
      else data.dataValue = cleanText(data.dataValue);
    });
  }
  function initEditor() {
    if (!window.CKEDITOR) return;
    if (CKEDITOR.instances && CKEDITOR.instances.aea_body) hookEditor(CKEDITOR.instances.aea_body);
    CKEDITOR.on('instanceReady', function (ev) {
      if (ev.editor && ev.editor.name === 'aea_body') hookEditor(ev.editor);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initEditor);
  else initEditor();
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
