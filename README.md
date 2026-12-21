# 业委会投票资格（leungking/poll-guard）

保护业委会标签下的 FoF Polls 投票：只有允许名单内的用户组可投，
禁止名单（物业服务/商家/临时受邀人员）deny 优先，其他组一律拒绝。

- 要求：Flarum ^2.1、PHP ^8.3、`flarum/tags`、`fof/polls` ^3.1。
- 标签/用户组不写死 ID：settings 解析
  （`hooey-poll-guard.committee_tag_slug` 默认 `hoa_election`，可 `committee_tag_id` 覆盖；
  `allowed_groups` 默认「认证住户,业委会成员」；
  `denied_groups` 默认「物业服务,商家,临时受邀人员」；
  逗号分隔，名称或数字 ID 均可）。
- 管理员自检/资格矩阵：`GET /api/hooey/admin/poll-eligibility`（仅管理员；
  含解析配置、缺失组警告、FoF Polls 是否就绪）。
- 允许组返回 ALLOW 是 FoF 语义要求（无 ALLOW 即默认拒绝），且不绕过讨论可见性：
  投票端点先按可见性加载 poll，再做 vote 检查。详见 `src/PollGuardDecision.php`。

纯 PHP 测试：`php tests/run.php`（资格决策纯函数）。
