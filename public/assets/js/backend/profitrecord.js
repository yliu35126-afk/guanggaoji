define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'profitrecord/index' + location.search,
                    del_url: 'profitrecord/del',
                    detail_url: 'profitrecord/detail',
                    table: 'profit_record',
                }
            });

            var table = $("#table");

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id')},
                        {field: 'order_id', title: __('订单ID'), operate: 'LIKE'},
                        {field: 'device_id', title: __('设备ID'), operate: 'LIKE'},
                        {field: 'user_id', title: __('用户ID'), operate: 'LIKE'},
                        {field: 'total_amount', title: __('总金额'), operate: 'BETWEEN'},
                        {field: 'profituser.nickname', title: __('分润用户'), operate: false},
                        {field: 'profit_role_text', title: __('分润角色'), operate: 'LIKE'},
                        {field: 'profit_percentage', title: __('分润比例'), operate: 'BETWEEN', formatter: function(value) { return value + '%'; }},
                        {field: 'profit_amount', title: __('分润金额'), operate: 'BETWEEN'},
                        {field: 'status', title: __('Status'), searchList: {"pending":__('待审核'),"approved":__('已通过'),"rejected":__('已拒绝'),"paid":__('已支付'),"1":__('已分润'),"0":__('失败')}, visible: false},
                        {field: 'status_text', title: __('Status'), operate: false},
                        {field: 'createtime', title: __('创建时间'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, 
                            buttons: [
                                {
                                    name: 'audit',
                                    title: __('审核'),
                                    classname: 'btn btn-xs btn-warning btn-dialog',
                                    icon: 'fa fa-check',
                                    url: 'profitrecord/audit',
                                    visible: function(row) {
                                        return row.status === 'pending';
                                    }
                                }
                            ],
                            formatter: Table.api.formatter.operate
                        }
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);

            // 导出按钮事件
            $(document).on('click', '.btn-export', function () {
                var ids = Table.api.selectedids(table);
                if (ids.length == 0) {
                    Toastr.error(__('请至少选择一条记录'));
                    return false;
                }
                window.open('profitrecord/export?ids=' + ids.join(','));
            });

            // 批量审核按钮事件
            $(document).on('click', '.btn-batch-audit', function () {
                var ids = Table.api.selectedids(table);
                if (ids.length == 0) {
                    Toastr.error(__('请至少选择一条记录'));
                    return false;
                }
                
                Layer.open({
                    type: 1,
                    title: __('批量审核'),
                    content: '<div style="padding:20px;">' +
                        '<form class="form-horizontal">' +
                        '<div class="form-group">' +
                        '<label class="col-sm-3 control-label">审核动作:</label>' +
                        '<div class="col-sm-9">' +
                        '<label class="radio-inline"><input type="radio" name="action" value="approve" checked> 通过</label>' +
                        '<label class="radio-inline"><input type="radio" name="action" value="reject"> 拒绝</label>' +
                        '</div>' +
                        '</div>' +
                        '<div class="form-group">' +
                        '<label class="col-sm-3 control-label">审核备注:</label>' +
                        '<div class="col-sm-9">' +
                        '<textarea name="remark" class="form-control" rows="3" placeholder="请输入审核备注"></textarea>' +
                        '</div>' +
                        '</div>' +
                        '</form>' +
                        '</div>',
                    btn: ['确定', '取消'],
                    yes: function(index) {
                        var action = $('input[name="action"]:checked').val();
                        var remark = $('textarea[name="remark"]').val();
                        
                        $.ajax({
                            url: 'profitrecord/batchAudit',
                            type: 'POST',
                            dataType: 'json',
                            data: {
                                ids: ids.join(','),
                                action: action,
                                remark: remark
                            },
                            success: function (ret) {
                                if (ret.code === 1) {
                                    Layer.close(index);
                                    Toastr.success(ret.msg);
                                    table.bootstrapTable('refresh');
                                } else {
                                    Toastr.error(ret.msg);
                                }
                            },
                            error: function () {
                                Toastr.error(__('网络错误'));
                            }
                        });
                    }
                });
            });

            // 批量支付按钮事件
            $(document).on('click', '.btn-batch-pay', function () {
                var ids = Table.api.selectedids(table);
                if (ids.length == 0) {
                    Toastr.error(__('请至少选择一条记录'));
                    return false;
                }
                
                Layer.open({
                    type: 1,
                    title: __('批量支付'),
                    content: '<div style="padding:20px;">' +
                        '<form class="form-horizontal">' +
                        '<div class="form-group">' +
                        '<label class="col-sm-3 control-label">支付方式:</label>' +
                        '<div class="col-sm-9">' +
                        '<select name="payment_method" class="form-control">' +
                        '<option value="balance">余额支付</option>' +
                        '<option value="alipay">支付宝</option>' +
                        '<option value="wechat">微信支付</option>' +
                        '<option value="bank">银行转账</option>' +
                        '</select>' +
                        '</div>' +
                        '</div>' +
                        '<div class="form-group">' +
                        '<label class="col-sm-3 control-label">支付备注:</label>' +
                        '<div class="col-sm-9">' +
                        '<textarea name="remark" class="form-control" rows="3" placeholder="请输入支付备注"></textarea>' +
                        '</div>' +
                        '</div>' +
                        '</form>' +
                        '</div>',
                    btn: ['确定', '取消'],
                    yes: function(index) {
                        var paymentMethod = $('select[name="payment_method"]').val();
                        var remark = $('textarea[name="remark"]').val();
                        
                        $.ajax({
                            url: 'profitrecord/pay',
                            type: 'POST',
                            dataType: 'json',
                            data: {
                                ids: ids.join(','),
                                payment_method: paymentMethod,
                                remark: remark
                            },
                            success: function (ret) {
                                if (ret.code === 1) {
                                    Layer.close(index);
                                    Toastr.success(ret.msg);
                                    table.bootstrapTable('refresh');
                                } else {
                                    Toastr.error(ret.msg);
                                }
                            },
                            error: function () {
                                Toastr.error(__('网络错误'));
                            }
                        });
                    }
                });
            });

            // 统计查询按钮事件
            $(document).on('click', '#btn-statistics', function () {
                var startDate = $('#start_date').val();
                var endDate = $('#end_date').val();
                var role = $('#role_filter').val();

                $.ajax({
                    url: 'profitrecord/statistics',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        start_date: startDate,
                        end_date: endDate,
                        role: role
                    },
                    success: function (ret) {
                        if (ret.code === 1) {
                            $('#total-amount').text(ret.data.total_amount);
                            
                            // 角色统计
                            var roleHtml = '<table class="table table-bordered"><thead><tr><th>角色</th><th>分润金额</th><th>记录数</th></tr></thead><tbody>';
                            $.each(ret.data.role_stats, function(index, item) {
                                roleHtml += '<tr><td>' + item.profit_role + '</td><td>' + item.total_amount + '</td><td>' + item.count + '</td></tr>';
                            });
                            roleHtml += '</tbody></table>';
                            $('#role-stats').html(roleHtml);
                            
                            // 用户统计
                            var userHtml = '<table class="table table-bordered"><thead><tr><th>用户</th><th>分润金额</th><th>记录数</th></tr></thead><tbody>';
                            $.each(ret.data.user_stats, function(index, item) {
                                var username = item.profituser ? item.profituser.nickname : '用户' + item.profit_user_id;
                                userHtml += '<tr><td>' + username + '</td><td>' + item.total_amount + '</td><td>' + item.count + '</td></tr>';
                            });
                            userHtml += '</tbody></table>';
                            $('#user-stats').html(userHtml);
                            
                            $('#statistics-result').show();
                        } else {
                            Toastr.error(ret.msg);
                        }
                    },
                    error: function () {
                        Toastr.error(__('网络错误'));
                    }
                });
            });
        },
        detail: function () {
            Controller.api.bindevent();
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    return Controller;
});