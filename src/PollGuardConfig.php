<?php

namespace Hooey\PollGuard;

use Flarum\Group\Group;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Tag;

/**
 * Resolves the committee tag and allowed/denied groups from settings,
 * never from hardcoded numeric IDs (old-site tag 7 / groups 6,11,12
 * drifted from the live forum and silently disabled the guard).
 *
 * Settings (Extend\Settings defaults in extend.php):
 * - hooey-poll-guard.committee_tag_slug (default hoa_election)
 * - hooey-poll-guard.committee_tag_id   (0 = resolve by slug)
 * - hooey-poll-guard.allowed_groups     (default 认证住户,业委会成员)
 * - hooey-poll-guard.denied_groups      (default 物业服务,商家,临时受邀人员)
 *
 * Group lists are comma-separated; each token is either a numeric group
 * ID or a group name matched against name_singular OR name_plural.
 * Tokens that resolve to nothing are reported as missing by the admin
 * eligibility endpoint instead of being silently dropped.
 */
class PollGuardConfig
{
    public const DEFAULT_ALLOWED = '认证住户,业委会成员';
    public const DEFAULT_DENIED = '物业服务,商家,临时受邀人员';

    /** @var array<string, mixed>|null per-request cache */
    private static ?array $cache = null;

    public static function resetCache(): void
    {
        self::$cache = null;
    }

    public static function settings(): SettingsRepositoryInterface
    {
        return resolve(SettingsRepositoryInterface::class);
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        $value = self::settings()->get('hooey-poll-guard.'.$key, $default);

        return $value === null || $value === '' ? $default : $value;
    }

    public static function committeeTagSlug(): string
    {
        return trim((string) self::setting('committee_tag_slug', 'hoa_election'));
    }

    public static function committeeTag(): ?Tag
    {
        return self::cached('tag', function (): ?Tag {
            $override = (int) self::setting('committee_tag_id', 0);

            if ($override > 0) {
                return Tag::where('id', $override)->first();
            }

            $slug = self::committeeTagSlug();

            return $slug !== '' ? Tag::where('slug', $slug)->first() : null;
        });
    }

    public static function committeeTagId(): ?int
    {
        $tag = self::committeeTag();

        return $tag ? (int) $tag->id : null;
    }

    /**
     * @return array{ids: int[], resolved: array<int, array{id:int, name:?string, token:string}>, missing: string[]}
     */
    public static function resolveGroupList(string $settingKey, string $default): array
    {
        return self::cached('groups:'.$settingKey, function () use ($settingKey, $default): array {
            $raw = (string) self::setting($settingKey, $default);
            $tokens = array_values(array_filter(array_map(
                fn (string $t): string => trim($t),
                preg_split('/[,，]/u', $raw) ?: []
            ), fn (string $t): bool => $t !== ''));

            $ids = [];
            $resolved = [];
            $missing = [];

            foreach ($tokens as $token) {
                $group = null;

                if (ctype_digit($token)) {
                    $group = Group::where('id', (int) $token)->first();
                } else {
                    $group = Group::where('name_singular', $token)
                        ->orWhere('name_plural', $token)
                        ->orderBy('id')
                        ->first();
                }

                if ($group) {
                    $id = (int) $group->id;

                    if (! in_array($id, $ids, true)) {
                        $ids[] = $id;
                        $resolved[] = [
                            'id' => $id,
                            'name' => $group->name_singular,
                            'token' => $token,
                        ];
                    }
                } else {
                    $missing[] = $token;
                }
            }

            return ['ids' => $ids, 'resolved' => $resolved, 'missing' => $missing];
        });
    }

    /** @return int[] */
    public static function allowedGroupIds(): array
    {
        return self::resolveGroupList('allowed_groups', self::DEFAULT_ALLOWED)['ids'];
    }

    /** @return int[] */
    public static function deniedGroupIds(): array
    {
        return self::resolveGroupList('denied_groups', self::DEFAULT_DENIED)['ids'];
    }

    public static function fofPollsPresent(): bool
    {
        if (! class_exists(\FoF\Polls\Poll::class)) {
            return false;
        }

        $enabled = self::settings()->get('extensions_enabled');
        $list = is_string($enabled) ? json_decode($enabled, true) : $enabled;

        return ! is_array($list) || in_array('fof-polls', $list, true);
    }

    /** Resolved configuration + warnings, for the admin endpoint. */
    public static function resolved(): array
    {
        $tag = self::committeeTag();
        $allowed = self::resolveGroupList('allowed_groups', self::DEFAULT_ALLOWED);
        $denied = self::resolveGroupList('denied_groups', self::DEFAULT_DENIED);
        $fofPolls = self::fofPollsPresent();

        $warnings = [];

        if (! $tag) {
            $warnings[] = '业委会标签未找到（slug='.self::committeeTagSlug().'，id 覆盖='.(int) self::setting('committee_tag_id', 0).'）：投票资格保护不生效。';
        }

        foreach ($allowed['missing'] as $name) {
            $warnings[] = '允许投票的用户组未找到：'.$name.'（该组将无法在业委会投票中投票）';
        }

        foreach ($denied['missing'] as $name) {
            $warnings[] = '禁止投票的用户组未找到：'.$name.'（创建该组后将自动生效）';
        }

        if ($allowed['ids'] === []) {
            $warnings[] = '没有任何允许投票的用户组解析成功：业委会投票将对所有非管理员关闭。';
        }

        if (! $fofPolls) {
            $warnings[] = 'FoF Polls 未安装或未启用：没有投票可保护。';
        }

        return [
            'committee_tag' => $tag ? [
                'id' => (int) $tag->id,
                'slug' => $tag->slug,
                'name' => $tag->name,
            ] : null,
            'committee_tag_slug_setting' => self::committeeTagSlug(),
            'committee_tag_id_override' => (int) self::setting('committee_tag_id', 0),
            'allowed_groups_setting' => (string) self::setting('allowed_groups', self::DEFAULT_ALLOWED),
            'denied_groups_setting' => (string) self::setting('denied_groups', self::DEFAULT_DENIED),
            'allowed_groups' => $allowed['resolved'],
            'denied_groups' => $denied['resolved'],
            'missing_allowed_groups' => $allowed['missing'],
            'missing_denied_groups' => $denied['missing'],
            'fof_polls_present' => $fofPolls,
            'warnings' => $warnings,
        ];
    }

    private static function cached(string $key, callable $resolver): mixed
    {
        if (self::$cache === null) {
            self::$cache = [];
        }

        if (! array_key_exists($key, self::$cache)) {
            self::$cache[$key] = $resolver();
        }

        return self::$cache[$key];
    }
}
