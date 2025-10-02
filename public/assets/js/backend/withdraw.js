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
                    table: 'withdraw',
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
                        {field: 'status', title: '状态', width: 90, searchList: {"pending":"待处理","processing":"处理中","success":"成功","failed":"失败","cancelled":"已取消"}, formatter: Table.api.formatter.status},
                        {field: 'trade_no', title: '转账单号', operate: 'LIKE'},
                        {field: 'remark', title: __('Remark'), operate: 'LIKE'},
                        {field: 'admin.nickname', title: '操作管理员', operate: false},
                        {field: 'createtime', title: __('Createtime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);

            // 绑定筛选按钮
            $(document).on('click', '.btn-filter-withdrawable', function () {
                statusFilter = 'pending'; // 可提现理解为“待处理”申请，尚未转账
                table.bootstrapTable('refresh');
            });
            $(document).on('click', '.btn-filter-pending', function () {
                statusFilter = 'processing'; // 待提现理解为“处理中”的申请
                table.bootstrapTable('refresh');
            });
            $(document).on('click', '.btn-filter-all', function () {
                statusFilter = null;
                table.bootstrapTable('refresh');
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
