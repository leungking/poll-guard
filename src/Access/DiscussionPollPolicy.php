<?php

namespace Hooey\PollGuard\Access;

use Flarum\Discussion\Discussion;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;
use Hooey\PollGuard\PollGuardConfig;
use Hooey\PollGuard\PollGuardDecision;

/**
 * Voting eligibility for committee polls.
 *
 * Verified against fof/polls 3.1.1: FoF\Polls\Access\PollPolicy::vote()
 * delegates to `$actor->can('polls.vote', $discussion)`. Dotted
 * abilities have no method of their own on a policy, so they arrive here
 * through can(). The Gate gives DENY priority over ALLOW, so a DENY here
 * always wins over any ALLOW from other policies (e.g. a tag-level vote
 * grant).
 *
 * Scope is deliberately narrow: only discussions carrying the resolved
 * committee tag (setting hooey-poll-guard.committee_tag_slug, default
 * hoa_election) are affected. Every other discussion returns null,
 * leaving existing behaviour (including public-board polls) untouched.
 * Allowed/denied groups are resolved by name from settings — see
 * PollGuardConfig and PollGuardDecision for the exact rules, including
 * why allowed groups return ALLOW (FoF requires an ALLOW somewhere or
 * the vote is denied by default) and why that cannot bypass discussion
 * visibility (the vote endpoint loads the poll through the visibility
 * scope first).
 */
class DiscussionPollPolicy extends AbstractPolicy
{
    /** Exposed for the admin vote-eligibility page (single source of truth). */
    public static function deniedGroupIds(): array
    {
        return PollGuardConfig::deniedGroupIds();
    }

    public static function allowedGroupIds(): array
    {
        return PollGuardConfig::allowedGroupIds();
    }

    public function can(User $actor, string $ability, Discussion $discussion): ?string
    {
        if ($ability !== 'polls.vote') {
            return null;
        }

        $decision = PollGuardDecision::decide(
            $actor->isGuest(),
            $actor->isAdmin(),
            array_map('intval', $actor->groups->pluck('id')->all()),
            PollGuardConfig::committeeTagId(),
            array_map('intval', $discussion->tags->pluck('id')->all()),
            PollGuardConfig::allowedGroupIds(),
            PollGuardConfig::deniedGroupIds()
        );

        return match ($decision) {
            'allow' => $this->allow(),
            'deny' => $this->deny(),
            default => null,
        };
    }
}
