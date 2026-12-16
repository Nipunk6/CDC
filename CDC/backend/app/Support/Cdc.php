<?php

namespace App\Support;

/**
 * Upgrade 3.8: fixed lists the portal uses in more than one place (validation, filters). Change a list here and every
 * check that uses it follows. Values that may differ per deployment live in config/cdc.php instead.
 */
final class Cdc
{
    public const FORM_TYPES = ['jnf', 'inf'];

    public const CYCLE_TYPES = ['fulltime', 'internship'];

    public const OPEN_CLOSED = ['open', 'closed'];

    public const ACCOUNT_STATUSES = ['active', 'suspended'];

    /** A reviewer's decision on a resume, proposal or branch change; REVIEW_STATUSES adds the waiting state. */
    public const REVIEW_DECISIONS = ['approved', 'rejected'];

    public const REVIEW_STATUSES = ['pending', 'approved', 'rejected'];

    /** JNF / INF form states; FORM_SETTABLE_STATUSES are the ones a reviewer may set (a company submits). */
    public const FORM_STATUSES = ['draft', 'submitted', 'under_review', 'accepted', 'rejected'];

    public const FORM_SETTABLE_STATUSES = ['draft', 'under_review', 'accepted', 'rejected'];

    public const POLICY_DOCUMENT_TYPES = ['pdf', 'link'];

    /** Laravel `in:` rule for one of these lists. */
    public static function in(array $values): string
    {
        return 'in:'.implode(',', $values);
    }
}
