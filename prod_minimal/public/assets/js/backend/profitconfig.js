// Cache cleared at: 2025-10-12 18:33:09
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
                        {field: 'status', title: '状态', searchList: {"0":"禁用","1":"启用"}, formatter: Table.api.formatter.status, operate: false},
                        // 新增启用奖品数量列（仅统计启用奖品）
                        {field: 'prize_count', title: '启用奖品数', operate: false, formatter: function (value) {
                            var count = parseInt(value || 0);
                            var labelClass = count >= 16 ? 'label label-success' : 'label label-warning';
                            var text = count >= 16 ? (count + ' 个，已满足') : (count + ' 个，需≥16');
                            return '<span class="' + labelClass + '">' + text + '</span>';
                        }},
                        // 操作列：默认格式化器；对ID=26隐藏删除按钮，避免误删尝试
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: function (value, row, index) {
                            var html = Table.api.formatter.operate.call(this, value, row, index);
                            try {
                                var id = (row && (row.id !== undefined)) ? parseInt(row.id) : 0;
                                if (id === 26 && typeof html === 'string') {
                                    // 移除单行删除按钮（包含 btn-delone 标识）
                                    html = html.replace(/<a[^>]*btn-delone[^>]*>.*?<\/a>/ig, '');
                                }
                            } catch (e) { /* noop */ }
                            return html;
                        }}
                    ]
                ]
            });

            // 绑定事件
            Table.api.bindevent(table);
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