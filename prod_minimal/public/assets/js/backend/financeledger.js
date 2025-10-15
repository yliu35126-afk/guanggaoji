// @ts-nocheck
/* eslint-disable */
define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'financeledger/index' + location.search,
                    table: 'finance_ledger'
                }
            });

            var table = $('#table');

            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID', width: 60},
                        {field: 'admin_id', title: '管理员ID', width: 90},
                        {field: 'type', title: '类型', searchList: {"income":"收入","expense":"支出","freeze":"冻结","unfreeze":"解冻","adjust":"调账"}},
                        {field: 'amount', title: '金额', operate: 'BETWEEN'},
                        {field: 'source_type', title: '来源类型', searchList: {"order":"订单","withdraw":"提现","profit":"分润","settlement":"结算","adjust":"调账"}},
                        {field: 'source_id', title: '来源ID', operate: 'LIKE'},
                        {field: 'balance_after', title: '余额快照', operate: 'BETWEEN'},
                        {field: 'remark', title: '备注', operate: 'LIKE'},
                        {field: 'createtime', title: '时间', operate:'RANGE', addclass:'datetimerange', formatter: Table.api.formatter.datetime}
                    ]
                ]
            });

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