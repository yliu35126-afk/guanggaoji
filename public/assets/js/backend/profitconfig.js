define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'profitconfig/index' + location.search,
                    add_url: 'profitconfig/add',
                    edit_url: 'profitconfig/edit',
                    del_url: 'profitconfig/del',
                    multi_url: 'profitconfig/multi',
                    import_url: 'profitconfig/import',
                    table: 'profit_config',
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
                        {field: 'config_name', title: '配置名称', operate: 'LIKE'},
                        {field: 'lottery_amount', title: '抽奖金额', operate: 'BETWEEN', formatter: function(value) {
                            return '¥' + parseFloat(value || 0).toFixed(2);
                        }},
                        {field: 'status', title: '状态', searchList: {"0":"禁用","1":"启用"}, formatter: Table.api.formatter.status},
                        {field: 'createtime', title: __('Createtime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'updatetime', title: __('Updatetime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
            
            // 权限控制：如果不是管理员，禁用编辑和删除操作
            if (typeof window.isAdmin !== 'undefined' && !window.isAdmin) {
                // 禁用编辑和删除按钮的点击事件
                $(document).on('click', '.btn-editone, .btn-delone', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    Toastr.error('只有管理员可以编辑分润配置');
                    return false;
                });
            }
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