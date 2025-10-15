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
                                    return '';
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
            var form = $("#withdraw-form").length ? $("#withdraw-form") : $("form[role=form]");
            var submitBtn = form.find('button[type=submit]');
            Form.api.bindevent(form, function (data, ret) {
                var message = ret && ret.msg ? ret.msg : '转账申请成功';
                var isWaitConfirm = false;
                var billNo = '';
                var amountText = '';
                if (ret && ret.data) {
                    billNo = ret.data.transfer_bill_no || '';
                    if (ret.data.state === 'WAIT_USER_CONFIRM') {
                        isWaitConfirm = true;
                        message += '<br><br><strong>重要提醒：</strong><br>';
                        message += '• 请通知用户到微信查看转账消息或到小程序“我的提现”页确认收款<br>';
                        message += '• 用户需要点击确认收款<br>';
                        message += '• 24小时内未确认将自动关闭';
                        if (billNo) {
                            message += '<br><br>微信转账单号：' + billNo;
                        }
                    }
                    if (ret.data.wechat_response && ret.data.wechat_response.amount) {
                        amountText = ret.data.wechat_response.amount + '元';
                    }
                }

                // 已移除“复制提醒文案”功能，改为单按钮提示

                if (isWaitConfirm) {
                    Layer.alert(message, {icon: 1, title: '转账申请成功', btn: ['知道了']}, function () {
                        try { Fast.api.close(); } catch (e) {}
                        try { parent.$ && parent.$('.btn-refresh').length && parent.$('.btn-refresh').trigger('click'); } catch (e) {}
                    });
                } else {
                    Layer.alert(message, {icon: 1, title: '转账申请成功', btn: ['知道了']}, function () {
                        try { Fast.api.close(); } catch (e) {}
                        try { parent.$ && parent.$('.btn-refresh').length && parent.$('.btn-refresh').trigger('click'); } catch (e) {}
                    });
                }
                return false;
            }, function (data, ret) {
                var raw = ret && ret.msg ? ret.msg : '申请未完成：请到微信确认或升级到最新版本';
                var friendly = raw;
                try {
                    // 去除“失败”字样并统一为“申请未完成”
                    friendly = friendly.replace(/提现失败/g, '申请未完成')
                                       .replace(/失败/g, '未完成')
                                       .replace(/^提现未?完成[:：]?/, '申请未完成：');
                } catch (e) {}

                // 追加操作引导
                var guidance = '<br><br>请引导用户：<br>' +
                    '• 打开微信，点击收到的“转账到零钱”消息或进入小程序“我的提现”页面完成确认。<br>' +
                    '• 注意：24小时内未确认会自动关闭。';
                if (/版本|过低|更新/.test(raw)) {
                    guidance += '<br>• 若提示微信版本过低，请升级到最新版本后再确认。';
                }

                Layer.alert((friendly + guidance), {icon: 0, title: '申请未完成', btn: ['知道了']}, function(){ /* no-op */ });

                submitBtn.prop('disabled', false).text('发起转账申请');
                return false;
            });
        }
    };
    return Controller;
});
