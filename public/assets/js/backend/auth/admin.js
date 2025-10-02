define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'auth/admin/index',
                    add_url: 'auth/admin/add',
                    edit_url: 'auth/admin/edit',
                    del_url: 'auth/admin/del',
                    multi_url: 'auth/admin/multi',
                }
            });

            var table = $("#table");

            //在表格内容渲染完成后回调的事件
            table.on('post-body.bs.table', function (e, json) {
                $("tbody tr[data-index]", this).each(function () {
                    if (parseInt($("td:eq(1)", this).text()) == Config.admin.id) {
                        $("input[type=checkbox]", this).prop("disabled", true);
                    }
                });
            });

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                columns: [
                    [
                        {field: 'state', checkbox: true, },
                        {field: 'id', title: 'ID'},
                        {field: 'username', title: __('Username')},
                        {field: 'nickname', title: __('Nickname')},
                        {field: 'groups_text', title: __('Group'), operate:false, formatter: Table.api.formatter.label},
                        {field: 'email', title: __('Email')},
                        {field: 'mobile', title: __('Mobile')},
                        {field: 'openid', title: '绑定状态', operate:false, formatter: function(value, row){
                            var bound = !!value;
                            var label = bound ? '<span class="label label-success">已绑定</span>' : '<span class="label label-default">未绑定</span>';
                            var short = bound ? (' <small style="margin-left:6px;color:#666">' + (value || '').substr(0,8) + '…</small>') : '';
                            return label + short;
                        }},
                        {field: 'status', title: __("Status"), searchList: {"normal":__('Normal'),"hidden":__('Hidden')}, formatter: Table.api.formatter.status},
                        {field: 'logintime', title: __('Login time'), formatter: Table.api.formatter.datetime, operate: 'RANGE', addclass: 'datetimerange', sortable: true},
                        {field: 'operate', title: __('Operate'), table: table, events: $.extend({}, Table.api.events.operate, {
                            'click .btn-withdraw': function (e, value, row, index) {
                                e.stopPropagation();
                                e.preventDefault();
                                Fast.api.open('auth/admin/withdraw?id=' + row.id, '管理员提现', {
                                    area: ['800px', '600px']
                                });
                            }
                        }), formatter: function (value, row, index) {
                                if(row.id == Config.admin.id){
                                    // 当前管理员行：提供快捷绑定入口
                                    var bindBtn = '<a href="/bind_wechat.html" target="_blank" class="btn btn-xs btn-info" title="绑定微信"><i class="fa fa-wechat"></i> 绑定微信</a>';
                                    return bindBtn;
                                }
                                var that = this;
                                var table = $(that).closest('.bootstrap-table').find('table');
                                var options = table.bootstrapTable('getOptions');
                                var pk = row[options.pk];
                                var name = options.extend.edit_name || __('Edit');
                                var title = options.extend.edit_title || name;
                                var classname = options.extend.edit_class || 'btn-primary';
                                var icon = options.extend.edit_icon || 'fa-pencil';
                                var text = options.extend.edit_text || '';
                                var extend = options.extend.edit_extend || '';
                                var link = options.extend.edit_url + "?id=" + pk;
                                // 提现按钮
                                var withdrawBtn = '<a href="javascript:;" class="btn btn-xs btn-success btn-withdraw" title="提现"><i class="fa fa-money"></i> 提现</a>';

                                // 编辑按钮
                                var editBtn = '<a href="' + link + '" class="btn btn-xs ' + classname + ' btn-editone" title="' + title + '" ' + extend + '><i class="fa ' + icon + '"></i> ' + text + '</a>';

                                // 删除按钮
                                var delname = options.extend.del_name || __('Del');
                                var deltitle = options.extend.del_title || delname;
                                var delclassname = options.extend.del_class || 'btn-danger';
                                var delicon = options.extend.del_icon || 'fa-trash';
                                var deltext = options.extend.del_text || '';
                                var delextend = options.extend.del_extend || '';
                                var dellink = options.extend.del_url + "?id=" + pk;
                                var delBtn = '<a href="' + dellink + '" class="btn btn-xs ' + delclassname + ' btn-delone" title="' + deltitle + '" ' + delextend + '><i class="fa ' + delicon + '"></i> ' + deltext + '</a>';

                                return withdrawBtn + ' ' + editBtn + ' ' + delBtn;
                            }}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        add: function () {
            Form.api.bindevent($("form[role=form]"));
        },
        edit: function () {
            Form.api.bindevent($("form[role=form]"));
        },
        withdraw: function () {
            Form.api.bindevent($("form[role=form]"));
        }
    };
    return Controller;
});
