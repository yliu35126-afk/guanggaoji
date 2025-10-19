define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {
    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'appversion/index',
                    add_url: 'appversion/add',
                    edit_url: 'appversion/edit',
                    del_url: 'appversion/del',
                    multi_url: 'appversion/multi',
                    table: 'app_version'
                }
            });

            var table = $("#table");
            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'version_code',
                sortOrder: 'desc',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID'},
                        {field: 'version_code', title: '版本码'},
                        {field: 'version_name', title: '版本名'},
                        {field: 'apk_url', title: 'APK地址', formatter: Table.api.formatter.url},
                        {field: 'force_update', title: '强制更新', formatter: function (value) { return value ? '<span class="label label-danger">是</span>' : '<span class="label label-success">否</span>'; }},
                        {field: 'release_time', title: '发布时间'},
                        {field: 'sha256', title: 'SHA256'},
                        {field: 'size', title: '大小(Bytes)'},
                        {field: 'update_log', title: '更新日志'},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        add: function () {
            Form.api.bindevent($("#add-form"));
        },
        edit: function () {
            Form.api.bindevent($("#edit-form"));
        }
    };
    return Controller;
});