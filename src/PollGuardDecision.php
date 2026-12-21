<?php

namespace Hooey\PollGuard;

/**
 * Pure voting-eligibility decision for committee-tagged discussions,
 * extracted so it can be unit-tested without Flarum (tests/run.php).
 *
 * Rules, in order:
 * 1. Guests and admins: null (guest cannot vote anyway; admin bypass is
 *    the Gate's job).
 * 2. Discussion without the committee tag: null (untouched).
 * 3. Committee tag unresolved (null): null — the guard cannot identify
 *    committee discussions; the admin eligibility endpoint warns.
 * 4. Member of any denied group: 'deny' (deny wins, even when also in
 *    an allowed group — e.g. 物业服务 staff who are also residents).
 * 5. Member of any allowed group: 'allow'.
 * 6. Everyone else in a committee discussion: 'deny'. Committee polls
 *    belong to allowed groups only; a stray tag-level vote grant to
 *    e.g. Member must not let non-residents vote. (Before 1.1.0 this
 *    returned null, so eligibility silently depended on tag grants.)
 *
 * Why 'allow' instead of null for allowed groups (verified against
 * fof/polls 3.1.1): FoF\Polls\Access\PollPolicy::vote() requires
 * $actor->can('polls.vote', $discussion); without an ALLOW from some
 * policy, a resident with no tag{id}.discussion.polls.vote grant is
 * denied by default. Returning ALLOW here is therefore what grants
 * residents the vote when the tag grant was never configured. It does
 * not bypass discussion visibility: the vote endpoint
 * (Commands\MultipleVotesPollHandler) loads the poll through
 * PollRepository::findOrFail(), whose visibility scope requires the
 * poll's post to be visible to the actor, before assertCan('vote').
 */
class PollGuardDecision
{
    /**
     * @param int[] $actorGroupIds
     * @param int[] $allowedGroupIds resolved allowed group ids
     * @param int[] $deniedGroupIds  resolved denied group ids
     * @param int[] $discussionTagIds
     * @return ?string 'allow' | 'deny' | null
     */
    public static function decide(
        bool $isGuest,
        bool $isAdmin,
        array $actorGroupIds,
        ?int $committeeTagId,
        array $discussionTagIds,
        array $allowedGroupIds,
        array $deniedGroupIds
    ): ?string {
        if ($isGuest || $isAdmin) {
            return null;
        }

        if ($committeeTagId === null) {
            return null;
        }

        $tagIds = array_map('intval', $discussionTagIds);

        if (! in_array($committeeTagId, $tagIds, true)) {
            return null;
        }

        $groupIds = array_map('intval', $actorGroupIds);

        if (! empty(array_intersect($groupIds, array_map('intval', $deniedGroupIds)))) {
            return 'deny';
        }

        if (! empty(array_intersect($groupIds, array_map('intval', $allowedGroupIds)))) {
            return 'allow';
        }

        return 'deny';
    }
}
