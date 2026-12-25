(function () {
  var app = flarum.reg.get('core', 'admin/app');
  app.initializers.add('leungking-poll-guard-admin', function () {
    app.registry.for('leungking-poll-guard')
      .registerSetting({ setting: 'hooey-poll-guard.committee_tag_slug', type: 'text', label: '业委会板块 slug', help: '只有带此标签的帖子投票受资格限制。当前站点为 hoa。改 slug 后投票资格立即按新板块判定。' })
      .registerSetting({ setting: 'hooey-poll-guard.committee_tag_id', type: 'number', label: '业委会板块 ID 覆盖（0=按 slug）', help: '一般填 0 按 slug 解析；填正数则优先按 ID，slug 不再生效。' })
      .registerSetting({ setting: 'hooey-poll-guard.allowed_groups', type: 'text', label: '允许投票的用户组', help: '逗号分隔，填组名或组 ID。默认：认证住户,业委会成员。不在允许组、也不是管理员的用户在业委会帖禁投。' })
      .registerSetting({ setting: 'hooey-poll-guard.denied_groups', type: 'text', label: '禁止投票的用户组（优先于允许）', help: '逗号分隔，填组名或组 ID。默认：物业服务,商家,临时受邀人员。即使同时在允许组也禁投。' });
  });
})();
module.exports = {};
