<?php

/*
 * Upgrade 3.9: the portal menus as first installed. The `menu_items` table (created and filled from this list by
 * its migration) is the live copy: super admins turn items on or off at Settings > Menus.
 *
 * Per item: key (unique per role), label, href (the page), icon (a key of frontend lib/menuicons.js), permission
 * (admin only: the staff permission needed to see it, 'super' = super admins only), exact (the link is active only
 * on that exact path), locked (cannot be turned off) and api (API path prefixes that belong to this page alone and
 * are refused while it is off). An API another page also uses is never listed, so turning one item off cannot break
 * another page (MenuBlockingTest checks every item).
 */

$item = fn (string $key, string $label, string $href, string $icon, array $extra = []) => [
    'key' => $key, 'label' => $label, 'href' => $href, 'icon' => $icon,
    'permission' => $extra['permission'] ?? null, 'exact' => $extra['exact'] ?? false,
    'locked' => $extra['locked'] ?? false, 'api' => $extra['api'] ?? [],
];

return [
    'roles' => [
        'admin' => [
            'Overview' => [
                $item('dashboard', 'Dashboard', '/admin', 'dashboard', ['permission' => 'dashboard', 'exact' => true, 'locked' => true]),
                $item('analytics', 'Analytics', '/admin/analytics', 'insights', ['permission' => 'dashboard']),
                $item('calendar', 'Calendar', '/admin/calendar', 'calendar', ['permission' => 'calendar', 'api' => ['api/admin/calendar']]),
                $item('reports', 'Reports', '/admin/reports', 'summarize', ['permission' => 'reports', 'api' => ['api/admin/reports']]),
            ],
            'Placement' => [
                $item('placement_cycles', 'Placements', '/admin/placement-cycles', 'flag', ['permission' => 'placement_cycles']),
                $item('job_profiles', 'Job Profiles', '/admin/postings', 'work', ['permission' => 'job_profiles']),
                $item('proposals', 'Proposals', '/admin/proposals', 'rule', ['permission' => 'proposals']),
                $item('events', 'Events', '/admin/events', 'event', ['permission' => 'events', 'api' => ['api/admin/events']]),
            ],
            'Companies & Forms' => [
                $item('jnf_reviews', 'JNF Reviews', '/admin/jnfs', 'assignment', ['permission' => 'form_reviews', 'api' => ['api/admin/jnfs']]),
                $item('inf_reviews', 'INF Reviews', '/admin/infs', 'school', ['permission' => 'form_reviews', 'api' => ['api/admin/infs']]),
                $item('companies', 'Companies', '/admin/companies', 'business', ['permission' => 'companies']),
                $item('company_history', 'Company History', '/admin/company-history', 'timeline', ['permission' => 'companies', 'api' => ['api/admin/company-history']]),
                $item('policy_documents', 'Policy Documents', '/admin/policy-documents', 'policy', ['permission' => 'policy_documents', 'api' => ['api/admin/policy-documents']]),
                $item('alumni_outreach', 'Alumni Outreach', '/admin/alumni-outreach', 'diversity', ['permission' => 'alumni_outreach', 'api' => ['api/admin/alumni-outreach']]),
            ],
            'Students' => [
                $item('students', 'Students', '/admin/students', 'groups', ['permission' => 'students']),
                $item('resumes', 'Resumes', '/admin/resumes', 'description', ['permission' => 'resumes']),
                $item('branch_changes', 'Branch Changes', '/admin/branch-changes', 'swap', ['permission' => 'branch_changes', 'api' => ['api/admin/branch-changes']]),
                $item('student_categories', 'Student Categories', '/admin/student-categories', 'label', ['permission' => 'student_categories']),
                $item('scpt', 'SCPT & SPOCs', '/admin/scpt', 'supervisor', ['permission' => 'scpt', 'api' => ['api/admin/scpt']]),
            ],
            'Engagement' => [
                $item('notices', 'Notices', '/admin/notices', 'campaign', ['permission' => 'notices']),
                $item('surveys', 'Surveys', '/admin/surveys', 'poll', ['permission' => 'surveys', 'api' => ['api/admin/surveys']]),
            ],
            'Settings' => [
                $item('settings', 'Settings', '/admin/settings', 'settings', ['permission' => 'settings', 'api' => ['api/admin/settings']]),
                $item('excel_templates', 'Excel Templates', '/admin/excel-templates', 'grid', ['permission' => 'excel_templates']),
                $item('audit_log', 'Audit Log', '/admin/audit-logs', 'history', ['permission' => 'audit_log', 'api' => ['api/admin/audit-logs']]),
                $item('login_log', 'Login Log', '/admin/login-logs', 'login', ['permission' => 'login_log', 'api' => ['api/admin/login-logs']]),
                $item('mail_log', 'Mail Log', '/admin/mail-logs', 'mail', ['permission' => 'super', 'locked' => true]),
                $item('upload_log', 'Upload Log', '/admin/uploads', 'upload', ['permission' => 'super', 'locked' => true]),
                $item('menus', 'Menus', '/admin/menus', 'menu', ['permission' => 'super', 'locked' => true]),
                $item('archive', 'Archive', '/admin/archive', 'archive', ['permission' => 'super', 'locked' => true]),
                $item('users', 'Users & Roles', '/admin/users', 'manage_accounts', ['permission' => 'super', 'locked' => true]),
            ],
        ],
        'student' => [
            'Overview' => [
                $item('dashboard', 'Dashboard', '/student', 'dashboard', ['exact' => true, 'locked' => true]),
                $item('calendar', 'Calendar', '/student/calendar', 'calendar', ['api' => ['api/student/calendar']]),
            ],
            'Placement' => [
                $item('job_profiles', 'Job Profiles', '/student/postings', 'work', ['api' => ['api/student/postings']]),
                $item('applications', 'My Applications', '/student/applications', 'assignment_done', ['api' => ['api/student/applications']]),
                $item('resumes', 'My Resumes', '/student/resumes', 'description'),
                $item('spoc', 'SPOC', '/student/spoc', 'support', ['api' => ['api/student/spoc']]),
            ],
            'Campus' => [
                $item('notices', 'Notices', '/student/notices', 'campaign', ['api' => ['api/student/notices']]),
                $item('surveys', 'Surveys', '/student/surveys', 'poll', ['api' => ['api/student/surveys']]),
                $item('events', 'Events', '/student/events', 'event', ['api' => ['api/student/events']]),
            ],
            'Account' => [
                $item('profile', 'Profile', '/student/profile', 'person', ['api' => ['api/student/branch-change']]),
            ],
        ],
        'company' => [
            'Overview' => [
                $item('dashboard', 'Dashboard', '/company', 'dashboard', ['exact' => true, 'locked' => true]),
                $item('calendar', 'Calendar', '/company/calendar', 'calendar'),
            ],
            'Forms' => [
                $item('jnf_form', 'JNF Form', '/company/jnf/new', 'assignment'),
                $item('inf_form', 'INF Form', '/company/inf/new', 'school'),
                $item('submissions', 'Submissions', '/company/submissions', 'inbox'),
            ],
            'Hiring' => [
                $item('job_profiles', 'Job Profiles', '/company/postings', 'work', ['api' => ['api/company/postings', 'api/company/events']]),
            ],
            'Account' => [
                $item('profile', 'Profile', '/company/profile', 'business'),
            ],
        ],
        'mentor' => [
            'Overview' => [
                $item('home', 'Home', '/mentor', 'dashboard', ['exact' => true, 'locked' => true]),
            ],
        ],
    ],
];
