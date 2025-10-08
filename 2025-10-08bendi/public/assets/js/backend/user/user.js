define(['jquery', 'bootstrap', 'fast', 'backend', 'table', 'form'], function ($, undefined, Fast, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格参数
            Table.api.init({
                extend: {
                    index_url: 'user/user/index' + location.search,
                    add_url: 'user/user/add',
                    edit_url: 'user/user/edit',
                    del_url: 'user/user/del',
                    multi_url: 'user/user/multi',
                    import_url: 'user/user/import',
                    table: 'user',
                    setagent_url: 'user/user/setagent',
                    removeagent_url: 'user/user/removeAgent',
                    checkagent_url: 'user/user/checkagent'
                }
            });

            var table = $("#table");

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'user.id',
                fixedColumns: true,
                fixedRightNumber: 1,
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id'), sortable: true},
                        {
                            field: 'group.name',
                            title: __('Group'),
                            operate: 'LIKE',
                            formatter: Table.api.formatter.search
                        },
                        {field: 'username', title: __('Username'), operate: 'LIKE'},
                        {field: 'openid', title: __('Openid'), operate: 'LIKE', table: 'user', class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'nickname', title: __('Nickname'), operate: 'LIKE'},
                        {field: 'email', title: __('Email'), operate: 'LIKE'},
                        {field: 'mobile', title: __('Mobile'), operate: 'LIKE'},
                        {
                            field: 'avatar',
                            title: __('Avatar'),
                            operate: false,
                            events: Table.api.events.image,
                            formatter: function (value, row, index) {
                                var src = value || '/assets/img/default-avatar.svg';
                                return '<a href="' + src + '" target="_blank">' +
                                    '<img src="' + src + '" alt="avatar" style="max-height:60px;max-width:120px" onerror="this.onerror=null;this.src=\'/assets/img/default-avatar.svg\';">' +
                                    '</a>';
                            }
                        },
                        {field: 'level', title: __('Level'), operate: 'BETWEEN', sortable: true},
                        {field: 'gender', title: __('Gender'), visible: false, searchList: {"1": __('Male'), "0": __('Female')}},
                        {field: 'score', title: __('Score'), operate: 'BETWEEN', sortable: true},
                        {field: 'successions', title: __('Successions'), visible: false, operate: 'BETWEEN'},
                        {field: 'maxsuccessions', title: __('Maxsuccessions'), visible: false, operate: 'BETWEEN'},
                        {field: 'logintime', title: __('Logintime'), operate: 'RANGE', addclass: 'datetimerange', autocomplete: false, formatter: Table.api.formatter.datetime},
                        {field: 'loginip', title: __('Loginip'), formatter: Table.api.formatter.search},
                        {field: 'jointime', title: __('Jointime'), operate: 'RANGE', addclass: 'datetimerange', autocomplete: false, formatter: Table.api.formatter.datetime},
                        {field: 'joinip', title: __('Joinip'), formatter: Table.api.formatter.search},
                        {field: 'status', title: __('Status'), operate: 'LIKE', formatter: Table.api.formatter.status},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
            
            // 绑定设置代理按钮事件
            $(document).on('click', '.btn-setagent', function () {
                var ids = Table.api.selectedids(table);
                if (ids.length === 0) {
                    Toastr.error(__('Please select at least one record'));
                    return false;
                }
                if (ids.length > 1) {
                    Toastr.error(__('Please select only one record'));
                    return false;
                }
                
                var userId = ids[0];
                
                // 首先检查用户是否已经是代理
                Fast.api.ajax({
                    url: $.fn.bootstrapTable.defaults.extend.checkagent_url,
                    data: {ids: userId},
                    type: 'post'
                }, function(data, ret) {
                    if (data.is_agent) {
                        Toastr.error('该用户已经是代理');
                        return false;
                    }
                    
                    Fast.api.open($.fn.bootstrapTable.defaults.extend.setagent_url + '?ids=' + userId, '设置用户为代理', {
                         callback: function() {
                             // 刷新表格
                             table.bootstrapTable('refresh');
                         }
                     });
                }, function(data, ret) {
                    // 错误处理回调
                    Toastr.error('检查代理状态失败: ' + (ret.msg || '未知错误'));
                });
            });
            
            // 绑定取消代理按钮事件
            $(document).on('click', '.btn-removeagent', function () {
                var ids = Table.api.selectedids(table);
                if (ids.length === 0) {
                    Toastr.error(__('Please select at least one record'));
                    return false;
                }
                if (ids.length > 1) {
                    Toastr.error(__('Please select only one record'));
                    return false;
                }
                
                var userId = ids[0];
                
                // 首先检查用户是否是代理
                Fast.api.ajax({
                    url: $.fn.bootstrapTable.defaults.extend.checkagent_url,
                    data: {ids: userId},
                    type: 'post'
                }, function(data, ret) {
                    if (!data.is_agent) {
                        Toastr.error('该用户不是代理');
                        return false;
                    }
                    
                    // 确认取消代理身份
                    Layer.confirm('确定要取消该用户的代理身份吗？', function(index) {
                        Fast.api.ajax({
                            url: $.fn.bootstrapTable.defaults.extend.removeagent_url,
                            data: {ids: userId},
                            type: 'post'
                        }, function(data, ret) {
                            Layer.close(index);
                            Toastr.success(ret.msg);
                            table.bootstrapTable('refresh');
                        });
                    });
                });
            });

            // 已移除“绑定为我的微信”按钮逻辑：请前往“个人资料”页手动绑定
        },
        add: function () {
            Controller.api.bindevent();
        },
        edit: function () {
            Controller.api.bindevent();
        },
        // 修复动作命名与路由一致，并防止表单不存在时报错
        setagent: function () {
            var $form = $("form[role=form]");
            if (!$form.length) { return; }
            // 仅绑定表单校验，省市区的联动与启用/禁用由模板内脚本负责，避免重复绑定造成冲突
            Form.api.bindevent($form);
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    return Controller;
});