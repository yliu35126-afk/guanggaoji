// @ts-nocheck
/* eslint-disable */
define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            var statusFilter = null; // 可选：'pending'、'processing'、null(全部)
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'withdraw/index' + location.search,
                    add_url: 'withdraw/add',
                    edit_url: 'withdraw/edit',
                    del_url: 'withdraw/del',
                    multi_url: 'withdraw/multi',
                    import_url: 'withdraw/import',
                    table: 'withdraw'
                }
            });

            var table = $("#table");

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                fixedColumns: true,
                fixedRightNumber: 1,
                queryParams: function (params) {
                    // 根据筛选按钮动态增加status条件
                    if (statusFilter) {
                        // FastAdmin 的buildparams会解析filter/op字段
                        var filter = {};
                        var op = {};
                        filter['status'] = statusFilter;
                        op['status'] = '=';
                        params.filter = JSON.stringify(filter);
                        params.op = JSON.stringify(op);
                    }
                    return params;
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id'), width: 60},
                        {field: 'user_id', title: __('User_id'), width: 80},
                        {field: 'amount', title: __('Amount'), operate:'BETWEEN', width: 100},
                        {field: 'status', title: '状态', width: 120, searchList: {"pending":"待处理","processing":"处理中","waiting_confirm":"等待确认","success":"成功","failed":"失败","cancelled":"已取消"}, formatter: Table.api.formatter.status},
                        {field: 'trade_no', title: '转账单号', operate: 'LIKE'},
                        {field: 'remark', title: __('Remark'), operate: 'LIKE'},
                        {field: 'admin.nickname', title: '操作管理员', operate: false},
                        {field: 'createtime', title: __('Createtime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, 
                         formatter: function(value, row, index) {
                             var actions = Table.api.formatter.operate.call(this, value, row, index);
                             
                             // 添加查询状态按钮
                             if (row.trade_no && (row.status === 'processing' || row.status === 'waiting_confirm')) {
                                 actions += ' <a href="javascript:;" class="btn btn-xs btn-info btn-query-status" data-id="' + row.id + '" data-trade-no="' + row.trade_no + '" title="查询状态"><i class="fa fa-search"></i></a>';
                             }
                             
                             // 添加取消转账按钮
                             if (row.status === 'waiting_confirm') {
                                 actions += ' <a href="javascript:;" class="btn btn-xs btn-warning btn-cancel-transfer" data-id="' + row.id + '" data-trade-no="' + row.trade_no + '" title="取消转账"><i class="fa fa-times"></i></a>';
                             }
                             
                             // 添加手动标记按钮
                             if (row.status === 'processing' || row.status === 'waiting_confirm') {
                                 actions += ' <a href="javascript:;" class="btn btn-xs btn-success btn-mark-success" data-id="' + row.id + '" title="标记成功"><i class="fa fa-check"></i></a>';
                                 actions += ' <a href="javascript:;" class="btn btn-xs btn-danger btn-mark-failed" data-id="' + row.id + '" title="标记失败"><i class="fa fa-close"></i></a>';
                             }
                             
                             return actions;
                         }}]
                    ]
            
            });

            // 为表格绑定事件
            Table.api.bindevent(table);

            // 绑定筛选按钮
            $(document).on('click', '.btn-filter-withdrawable', function () {
                statusFilter = 'pending'; // 可提现理解为"待处理"申请，尚未转账
                table.bootstrapTable('refresh');
            });
            $(document).on('click', '.btn-filter-pending', function () {
                statusFilter = 'processing'; // 待提现理解为"处理中"的申请
                table.bootstrapTable('refresh');
            });
            $(document).on('click', '.btn-filter-waiting', function () {
                statusFilter = 'waiting_confirm'; // 等待用户确认收款
                table.bootstrapTable('refresh');
            });
            $(document).on('click', '.btn-filter-all', function () {
                statusFilter = null;
                table.bootstrapTable('refresh');
            });
            
            // 绑定操作按钮事件
            $(document).on('click', '.btn-query-status', function () {
                var id = $(this).data('id');
                var tradeNo = $(this).data('trade-no');
                
                $.post('withdraw/querystatus', {id: id, out_bill_no: tradeNo}, function(data) {
                    if (data.code === 1) {
                        Toastr.success('查询成功：' + data.data.state);
                        table.bootstrapTable('refresh');
                    } else {
                        Toastr.error(data.msg || '查询失败');
                    }
                }, 'json');
            });
            
            $(document).on('click', '.btn-cancel-transfer', function () {
                var id = $(this).data('id');
                var tradeNo = $(this).data('trade-no');
                
                Layer.confirm('确定要取消这笔转账吗？', function() {
                    $.post('withdraw/canceltransfer', {id: id, out_bill_no: tradeNo}, function(data) {
                        if (data.code === 1) {
                            Toastr.success('取消成功');
                            table.bootstrapTable('refresh');
                        } else {
                            Toastr.error(data.msg || '取消失败');
                        }
                    }, 'json');
                });
            });
            
            $(document).on('click', '.btn-mark-success', function () {
                var id = $(this).data('id');
                
                Layer.confirm('确定要手动标记为成功吗？', function() {
                    $.post('withdraw/marksuccess', {ids: id}, function(data) {
                        if (data.code === 1) {
                            Toastr.success('标记成功');
                            table.bootstrapTable('refresh');
                        } else {
                            Toastr.error(data.msg || '标记失败');
                        }
                    }, 'json');
                });
            });
            
            $(document).on('click', '.btn-mark-failed', function () {
                var id = $(this).data('id');
                
                Layer.confirm('确定要手动标记为失败吗？', function() {
                    $.post('withdraw/markfailed', {ids: id}, function(data) {
                        if (data.code === 1) {
                            Toastr.success('标记为失败成功');
                            table.bootstrapTable('refresh');
                        } else {
                            Toastr.error(data.msg || '标记失败');
                        }
                    }, 'json');
                });
            });
        },
        add: function () {
            Controller.api.bindevent();
        },
        edit: function () {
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
