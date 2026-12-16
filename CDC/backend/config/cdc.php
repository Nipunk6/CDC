<?php

/*
 * CDC portal values shared across the backend (upgrade 3.8 adds more). Change a value here and every use follows.
 */
return [

    // Upgrade 1.3: what an API error says when the code that raised it gave no message of its own (or, for 5xx,
    // always: an internal error message is never shown). 422 keeps Laravel's field messages.
    'error_messages' => [
        400 => 'The request could not be read. Check what you entered and try again.',
        401 => 'Your session has ended. Sign in again to continue.',
        403 => 'You do not have permission to do this.',
        404 => 'Not found. It may have been removed, or the address is wrong.',
        405 => 'This action is not allowed here.',
        409 => 'This changed while you were working. Reload the page and try again.',
        413 => 'The file is too large.',
        419 => 'Your session has expired. Sign in again to continue.',
        422 => 'Some of the details are not valid. Check the highlighted fields.',
        429 => 'Too many requests. Wait a minute and try again.',
        500 => 'Something went wrong on our side. Try again; if it keeps happening, tell the CDC office.',
        503 => 'The portal is being updated. Try again in a few minutes.',
    ],

    /*
     * Upgrade 2.6: every upload type, its fixed folder, allowed extensions (checked against the file's real content,
     * App\Support\UploadType) and size limit in KB. `disk` = where the working copy goes (`public` only for files
     * the portal shows openly: company logos, company form files, policy documents); null = keep the original only
     * (spreadsheet imports are read, never served). Every original is also kept on the private disk for the
     * Upload Log (upgrade 2.7). `label` is what the Upload Log shows.
     */
    'uploads' => [
        'original_disk' => 'local',
        'original_dir' => 'upload-originals',
        'types' => [
            'student_photo' => ['label' => 'Student photo', 'disk' => 'local', 'dir' => 'student-photos', 'extensions' => ['jpg', 'jpeg', 'png'], 'max_kb' => 1024],
            'resume' => ['label' => 'Resume', 'disk' => 'local', 'dir' => 'resumes', 'extensions' => ['pdf'], 'max_kb' => 2048],
            'notice_attachment' => ['label' => 'Notice attachment', 'disk' => 'local', 'dir' => 'notices', 'extensions' => ['pdf'], 'max_kb' => 5120],
            'stage_email_attachment' => ['label' => 'Stage email attachment', 'disk' => 'local', 'dir' => 'stage-emails', 'extensions' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 5120],
            'posting_document' => ['label' => 'Job profile document', 'disk' => 'local', 'dir' => 'posting-documents', 'extensions' => ['pdf'], 'max_kb' => 5120],
            'survey_answer' => ['label' => 'Survey answer file', 'disk' => 'local', 'dir' => 'surveys', 'extensions' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 5120],
            'proposal_upload' => ['label' => 'Company proposal sheet', 'disk' => 'local', 'dir' => 'proposal-uploads', 'extensions' => ['csv', 'txt', 'xlsx', 'xls'], 'max_kb' => 5120],
            'account_logo' => ['label' => 'Portal logo', 'disk' => 'local', 'dir' => 'branding', 'extensions' => ['png', 'jpg', 'jpeg', 'webp'], 'max_kb' => 1024],
            'company_logo' => ['label' => 'Company logo', 'disk' => 'public', 'dir' => 'company-logos', 'extensions' => ['jpg', 'jpeg', 'png', 'webp'], 'max_kb' => 2048],
            'company_form_file' => ['label' => 'Company form file', 'disk' => 'public', 'dir' => 'company-forms', 'extensions' => ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg'], 'max_kb' => 5120],
            'policy_document' => ['label' => 'Policy document', 'disk' => 'public', 'dir' => 'policy-documents', 'extensions' => ['pdf'], 'max_kb' => 5120],
            'spreadsheet_import' => ['label' => 'Spreadsheet import', 'disk' => null, 'dir' => null, 'extensions' => ['csv', 'txt', 'xlsx', 'xls'], 'max_kb' => 5120],
        ],
    ],

    /*
     * Upgrade 4.12: archive ZIPs (kept on the private disk under `dir`) and the database backup taken right before a
     * placement's data is deleted (`backup_dir`, never inside the public folder; `mysqldump` = the program to run).
     */
    'archive' => [
        'dir' => 'archives',
        'backup_dir' => env('CDC_BACKUP_DIR', storage_path('app/private/db-backups')),
        'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),
    ],

];
