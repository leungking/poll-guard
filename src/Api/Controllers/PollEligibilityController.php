<?php

namespace Hooey\PollGuard\Api\Controllers;

use Flarum\Group\Group;
use Flarum\Group\Permission;
use Flarum\Http\RequestUtil;
use Flarum\User\Exception\PermissionDeniedException;
use Hooey\PollGuard\PollGuardConfig;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET /hooey/admin/poll-eligibility — admin only (verified: guests and
 * non-admins get PermissionDeniedException before any data is read).
 *
 * Vote-eligibility overview + self-check, computed live from resolved
 * configuration: committee tag and allowed/denied groups come from
 * PollGuardConfig (settings + name/slug resolution), tag-level vote
 * grants come from group_permission. The matrix is built from resolved
 * IDs only — allowed, denied, granted, plus any existing community role
 * groups by name — and mirrors PollGuardDecision: denied wins, then
 * allowed, everyone else is denied in committee discussions even if a
 * tag grant exists (such grants are flagged in warnings).
 */
class PollEligibilityController implements RequestHandlerInterface
{
    /** Community role groups shown in the matrix when they exist. */
    private const MATRIX_GROUP_NAMES = [
        '认证住户', '业委会成员', '业委会筹备组', '楼栋联络员',
        '小区志愿者', '物业服务', '商家', '临时受邀人员',
    ];

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);

        if ($actor->isGuest() || ! $actor->isAdmin()) {
            throw new PermissionDeniedException();
        }

        $resolved = PollGuardConfig::resolved();
        $tagId = PollGuardConfig::committeeTagId();
        $allowed = PollGuardConfig::allowedGroupIds();
        $denied = PollGuardConfig::deniedGroupIds();

        $granted = [];

        if ($tagId !== null) {
            foreach (Permission::where('permission', 'tag'.$tagId.'.discussion.polls.vote')->get() as $row) {
                $granted[] = (int) $row->group_id;
            }
        }

        // Matrix groups: resolved allowed/denied/granted plus existing
        // role groups by name. No hardcoded numeric IDs.
        $matrixIds = array_merge($allowed, $denied, $granted);

        foreach (self::MATRIX_GROUP_NAMES as $name) {
            $group = Group::where('name_singular', $name)
                ->orWhere('name_plural', $name)
                ->orderBy('id')
                ->first();

            if ($group) {
                $matrixIds[] = (int) $group->id;
            }
        }

        $matrixIds = array_values(array_unique(array_map('intval', $matrixIds)));

        $names = Group::whereIn('id', $matrixIds)->get()->keyBy('id');

        $nameOf = function (int $id) use ($names): ?string {
            return isset($names[$id]) ? $names[$id]->name_singular : null;
        };

        $listOf = function (array $ids) use ($nameOf): array {
            $out = [];

            foreach ($ids as $id) {
                $out[] = ['id' => (int) $id, 'name' => $nameOf((int) $id)];
            }

            return $out;
        };

        $matrix = [];

        foreach ($matrixIds as $id) {
            if (in_array($id, $denied, true)) {
                $result = 'denied';
                $reason = 'policy-deny';
            } elseif (in_array($id, $allowed, true)) {
                $result = 'allowed';
                $reason = 'policy-allow';
            } else {
                $result = 'denied';
                $reason = 'not-allowed';
            }

            $matrix[] = [
                'id' => $id,
                'name' => $nameOf($id),
                'result' => $result,
                'reason' => $reason,
                'has_tag_grant' => in_array($id, $granted, true),
            ];
        }

        $warnings = $resolved['warnings'];

        foreach ($granted as $groupId) {
            if (in_array($groupId, $denied, true)) {
                $warnings[] = '用户组「'.($nameOf($groupId) ?? $groupId).'」有标签投票授权，但被投票资格策略禁止（deny 优先），授权不生效。';
            } elseif (! in_array($groupId, $allowed, true)) {
                $warnings[] = '用户组「'.($nameOf($groupId) ?? $groupId).'」有标签投票授权，但不在允许名单内，业委会投票仍会被策略禁止；如需放行请加入 hooey-poll-guard.allowed_groups。';
            }
        }

        foreach ($allowed as $groupId) {
            if (! in_array($groupId, $granted, true)) {
                $warnings[] = '用户组「'.($nameOf($groupId) ?? $groupId).'」在允许名单内，但缺少受限标签的投票授权（tag'.$tagId.'.discussion.polls.vote），flarum/tags 会先行拒绝，实际无法投票；请在后台标签权限中授予该组投票权限。';
            }
        }

        return new JsonResponse(['data' => [
            'committee_tag_id' => $tagId,
            'vote_grant_groups' => $listOf($granted),
            'denied_groups' => $listOf($denied),
            'allowed_by_policy_groups' => $listOf($allowed),
            'matrix' => $matrix,
            'resolved_config' => $resolved,
            'warnings' => $warnings,
        ]]);
    }
}
