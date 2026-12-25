<?php

use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Hooey\PollGuard\Access\DiscussionPollPolicy;
use Hooey\PollGuard\Api\Controllers\PollEligibilityController;

return [
    new Extend\Locales(__DIR__.'/locale'),
    (new Extend\Frontend('admin'))->js(__DIR__.'/js/admin.js'),

    // Tag/group IDs are resolved from these settings (slug/name based,
    // numeric override optional) — see PollGuardConfig. No site-specific
    // numeric IDs are hardcoded anywhere in this extension.
    (new Extend\Settings())
        ->default('hooey-poll-guard.committee_tag_slug', 'hoa_election')
        ->default('hooey-poll-guard.committee_tag_id', 0)
        ->default('hooey-poll-guard.allowed_groups', '认证住户,业委会成员')
        ->default('hooey-poll-guard.denied_groups', '物业服务,商家,临时受邀人员'),

    (new Extend\Policy())
        ->modelPolicy(Discussion::class, DiscussionPollPolicy::class),

    (new Extend\Routes('api'))
        ->get('/hooey/admin/poll-eligibility', 'hooey.admin.poll-eligibility', PollEligibilityController::class),
];
