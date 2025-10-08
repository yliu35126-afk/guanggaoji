define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格
            Table.api.init({
                extend: {
                    index_url: 'agent/region' + location.search,
                    table: 'area',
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
                        {field: 'id', title: __('Id'), operate: false},
                        {field: 'agent_name', title: '代理名称', operate: 'LIKE'},
                        {field: 'name', title: '区域名称', operate: 'LIKE'},
                        {field: 'level', title: '区域级别', operate: 'LIKE', searchList: {"省级": "省级", "市级": "市级", "区县级": "区县级"}},
                        {field: 'mergename', title: '完整路径', operate: 'LIKE'},
                        {field: 'agent_type', title: '代理类型', operate: 'LIKE', searchList: {"province": "省代理", "city": "市代理", "district": "区代理"}},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    return Controller;
});