// @ts-nocheck
/* eslint-disable */
define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {
    var Controller = {
        index: function () {
            Table.api.init({
                extend: {
                    index_url: 'settlement/index' + location.search,
                    generate_url: 'settlement/generate',
                    table: 'settlement_batch'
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
                        {field: 'batch_no', title: '批次号', operate: 'LIKE'},
                        {field: 'role_type', title: '角色类型', searchList: {"merchant":"商户","agent":"代理"}},
                        {field: 'total_amount', title: '总金额', operate: 'BETWEEN'},
                        {field: 'total_count', title: '笔数'},
                        {field: 'status', title: '状态', searchList: {"pending":"待结算","settled":"已结算","failed":"失败"}},
                        {field: 'start_time', title: '开始时间', operate:'RANGE', addclass:'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'end_time', title: '结束时间', operate:'RANGE', addclass:'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'createtime', title: '创建时间', operate:'RANGE', addclass:'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: '操作', events: Table.api.events.operate, formatter: Table.api.formatter.operate, buttons: [
                            {
                                name: 'detail',
                                title: '详情',
                                classname: 'btn btn-xs btn-info btn-dialog',
                                icon: 'fa fa-eye',
                                url: 'settlement/detail'
                            },
                            {
                                name: 'execute',
                                title: '执行结算',
                                classname: 'btn btn-xs btn-success btn-ajax',
                                icon: 'fa fa-play',
                                url: 'settlement/execute',
                                confirm: '确认执行该批次结算？',
                                visible: function (row) { return row.status === 'pending'; }
                            }
                        ]}
                    ]
                ]
            });

            Table.api.bindevent(table);

            // 生成结算批次
            $(document).on('click', '.btn-generate', function () {
                Layer.open({
                    type: 1,
                    title: '生成结算批次',
                    area: ['420px', '300px'],
                    content: '<div style="padding:15px">' +
                        '<form class="form-horizontal">' +
                        '<div class="form-group"><label class="col-sm-3 control-label">角色:</label><div class="col-sm-9">' +
                        '<select class="form-control" name="role_type"><option value="merchant">商户</option><option value="agent">代理</option></select>' +
                        '</div></div>' +
                        '<div class="form-group"><label class="col-sm-3 control-label">开始:</label><div class="col-sm-9">' +
                        '<input type="text" class="form-control datetimepicker" name="start" placeholder="YYYY-MM-DD" />' +
                        '</div></div>' +
                        '<div class="form-group"><label class="col-sm-3 control-label">结束:</label><div class="col-sm-9">' +
                        '<input type="text" class="form-control datetimepicker" name="end" placeholder="YYYY-MM-DD" />' +
                        '</div></div>' +
                        '</form></div>',
                    btn: ['确定', '取消'],
                    success: function(){
                        require(['datetimepicker'], function(){
                            $(".datetimepicker").datetimepicker({
                                format: 'yyyy-mm-dd',
                                minView: 2,
                                autoclose: true,
                                language: 'zh-CN'
                            });
                        });
                    },
                    yes: function(index){
                        var roleType = $('select[name="role_type"]').val();
                        var start = $('input[name="start"]').val();
                        var end = $('input[name="end"]').val();
                        Fast.api.ajax({
                            url: $.fn.bootstrapTable.defaults.extend.generate_url,
                            type: 'post',
                            data: {role_type: roleType, start: start, end: end}
                        }, function(){
                            Layer.close(index);
                            table.bootstrapTable('refresh');
                            return false;
                        });
                    }
                });
            });
        },
        api: { bindevent: function(){ Form.api.bindevent($("form[role=form]")); } }
    };

    return Controller;
});