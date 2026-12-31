<?php

namespace App\Modules\Identity\Approvals;

use App\Modules\Identity\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Enforces approval separation (Sprint 5 §3.6, ADR-040).
 *
 * - With **four-eyes** on, an approver who is also the author is refused.
 * - With it off (the default, because a one-person team can't separate duties), self-approval
 *   is allowed but never silent: the caller records the returned note in the approval history,
 *   and the admin screens show that the policy is off.
 * - With **separate publisher** on, the approver may not also publish (or record submission).
 *
 * Nothing here is bypassed for administrators: the rule applies to every role.
 */
class ApprovalPolicies
{
    public function for(ApprovalDomain $domain): ApprovalPolicy
    {
        $policy = ApprovalPolicy::query()->where('domain', $domain)->first();
        if ($policy === null) {
            $policy = new ApprovalPolicy;
            $policy->domain = $domain;
            $policy->four_eyes = false;
            $policy->separate_publisher = false;
        }

        return $policy;
    }

    public function fourEyes(ApprovalDomain $domain): bool
    {
        return $this->for($domain)->four_eyes;
    }

    /**
     * Checks an approval (or security review) against the authors of the record.
     *
     * @param  list<?int>  $authorIds
     * @return ?string a note to record in the approval history when the approver is also an author
     *
     * @throws ValidationException when four-eyes is on and the approver is an author
     */
    public function checkApproval(ApprovalDomain $domain, User $approver, array $authorIds, string $field = 'approval'): ?string
    {
        if (! in_array($approver->id, array_filter($authorIds), true)) {
            return null;
        }
        if ($this->fourEyes($domain)) {
            throw ValidationException::withMessages([$field => "Four-eyes approval is on for {$domain->label()}: someone other than {$domain->authorDescription()} must approve."]);
        }

        return "Self-approved: four-eyes approval is off for {$domain->label()}.";
    }

    /**
     * Checks a publication or submission step against the approver.
     *
     * @return ?string a note to record when the same person approved and published
     *
     * @throws ValidationException when separate publication is required
     */
    public function checkPublication(ApprovalDomain $domain, User $publisher, ?int $approverId, string $field = 'publication'): ?string
    {
        if ($approverId === null || $publisher->id !== $approverId) {
            return null;
        }
        if ($this->for($domain)->separate_publisher) {
            throw ValidationException::withMessages([$field => "Separate publication is on for {$domain->label()}: someone other than the approver must take this step."]);
        }

        return null;
    }

    /** @param list<?string> $notes */
    public static function joinNotes(array $notes): ?string
    {
        $notes = array_values(array_filter($notes, fn (?string $n) => $n !== null && trim($n) !== ''));

        return $notes === [] ? null : implode(' ', $notes);
    }
}
