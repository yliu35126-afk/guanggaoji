define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'order/index' + location.search,
                    add_url: 'order/add',
                    edit_url: 'order/edit',
                    del_url: 'order/del',
                    multi_url: 'order/multi',
                    import_url: 'order/import',
                    table: 'order',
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
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id')},
                        {field: 'order_id', title: __('Order_id'), operate: 'LIKE'},
                        {field: 'device_id', title: __('Device_id'), operate: 'LIKE'},
                        {field: 'pay_user', title: __('Pay_user'), operate: 'LIKE'},
                        {field: 'openid', title: __('Openid'), operate: 'LIKE'},
                        {field: 'order_amount', title: __('Order_amount'), operate:'BETWEEN', 
                         formatter: function(value, row, index) {
                             if (value == null || value === undefined || value === '') {
                                 return '<span class="text-muted">-</span>';
                             }
                             // 直接显示元（数据库存储的就是decimal元）
                             var amountInYuan = parseFloat(value).toFixed(2);
                             return '<span style="color: #e74c3c; font-weight: bold;">' + amountInYuan + ' 元</span>';
                         }
                        },
                        {field: 'balance', title: __('Balance'), operate:'BETWEEN', visible: false},
                        {field: 'order_status', title: __('Order_status'), searchList: {"0":__('Order_status 0'),"1":__('Order_status 1'),"2":__('Order_status 2'),"3":__('Order_status 3'),"4":__('Order_status 4')}, formatter: Table.api.formatter.status},
                        {field: 'pay_status', title: __('Pay_status'), searchList: {"pending":__('Pay_status pending'),"paid":__('Pay_status paid'),"cancelled":__('Pay_status cancelled'),"refunded":__('Pay_status refunded')}, formatter: Table.api.formatter.status},
                        {field: 'wx_transaction_id', title: __('Wx_transaction_id'), operate: 'LIKE'},
                        {field: 'refund_id', title: __('Refund_id'), operate: 'LIKE'},
                        {field: 'paid_time', title: __('Paid_time'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'refund_time', title: __('Refund_time'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'verification_code', title: '核销码', operate: 'LIKE', 
                         formatter: function(value, row, index) {
                             if (!value) {
                                 return '<span class="text-muted">未生成</span>';
                             }
                             
                             // 使用在线二维码生成服务
                             var qrcodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=60x60&data=' + encodeURIComponent(value);
                             return '<div style="text-align: center;">' +
                                    '<img src="' + qrcodeUrl + '" style="width: 60px; height: 60px; cursor: pointer;" onclick="showQrcodeModal(\'' + value + '\', \'' + value + '\')" />' +
                                    '<br><small style="font-size: 10px;">' + value + '</small>' +
                                    '</div>';
                         }
                        },
                        {field: 'verification_status', title: '核销状态', searchList: {"0":"未核销","1":"已核销"}, formatter: Table.api.formatter.status},
                        {field: 'verification_time', title: '核销时间', operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'prize.prize_name', title: __('Prize_name'), operate: 'LIKE'},
                        {field: 'createtime', title: __('Createtime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'updatetime', title: __('Updatetime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, 
                         formatter: function(value, row, index) {
                             var operate = Table.api.formatter.operate.call(this, value, row, index);
                             
                             // 添加核销相关按钮
                             if (row.verification_code && row.verification_status == 0) {
                                 operate += '<a href="javascript:;" class="btn btn-xs btn-success btn-verify" data-id="' + row.id + '" data-action="verify" title="核销"><i class="fa fa-check"></i></a> ';
                             }
                             if (row.verification_status == 1) {
                                 operate += '<a href="javascript:;" class="btn btn-xs btn-warning btn-verify" data-id="' + row.id + '" data-action="unverify" title="取消核销"><i class="fa fa-undo"></i></a> ';
                             }

                             // 退款按钮：仅在已支付、未核销且存在微信交易号时显示
                             var canRefund = (row.pay_status === 'paid' && parseInt(row.verification_status) === 0 && row.wx_transaction_id);
                             if (canRefund) {
                                 operate += '<a href="javascript:;" class="btn btn-xs btn-danger btn-refund" data-id="' + row.id + '" title="退款"><i class="fa fa-credit-card"></i></a> ';
                             }
                              
                              return operate;
                         }
                        }
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
            
            // 生成核销码按钮事件
            $(document).on('click', '.btn-generate-code', function () {
                var ids = Table.api.selectedids(table);
                if (ids.length == 0) {
                    Toastr.error(__('Please select at least one record'));
                    return;
                }
                Layer.confirm(__('Are you sure you want to generate verification codes for selected orders?'), function (index) {
                    $.ajax({
                        url: 'order/generateCode',
                        type: 'post',
                        dataType: 'json',
                        data: {ids: ids.join(',')},
                        success: function (ret) {
                            if (ret.code == 1) {
                                table.bootstrapTable('refresh');
                                Toastr.success(ret.msg);
                            } else {
                                Toastr.error(ret.msg);
                            }
                            Layer.close(index);
                        }
                    });
                });
            });
            
            // 核销/取消核销按钮事件
            $(document).on('click', '.btn-verify', function () {
                var id = $(this).data('id');
                var action = $(this).data('action');
                var url = action == 'verify' ? 'order/verify' : 'order/unverify';
                var msg = action == 'verify' ? '确定要核销这个订单吗？' : '确定要取消核销这个订单吗？';
                
                Layer.confirm(msg, function (index) {
                    $.ajax({
                        url: url,
                        type: 'post',
                        dataType: 'json',
                        data: {id: id},
                        success: function (ret) {
                            if (ret.code == 1) {
                                table.bootstrapTable('refresh');
                                Toastr.success(ret.msg);
                            } else {
                                Toastr.error(ret.msg);
                            }
                            Layer.close(index);
                        }
                    });
                });
            });

            // 退款按钮事件
            $(document).on('click', '.btn-refund', function () {
                var id = $(this).data('id');
                Layer.confirm('确定对该订单发起退款吗？该操作将调用微信退款接口。', function (index) {
                    $.ajax({
                        url: 'order/refund',
                        type: 'post',
                        dataType: 'json',
                        data: {id: id},
                        success: function (ret) {
                            if (ret.code == 1) {
                                table.bootstrapTable('refresh');
                                Toastr.success(ret.msg || '退款成功');
                            } else {
                                Toastr.error(ret.msg || '退款失败');
                            }
                            Layer.close(index);
                        },
                        error: function () {
                            Layer.close(index);
                            Toastr.error('请求失败，请稍后重试');
                        }
                    });
                });
            });
            
            // 添加显示二维码大图的函数到全局
            window.showQrcodeModal = function(qrcodeText, verificationCode) {
                // 使用在线二维码生成服务生成大尺寸二维码
                var largeQrcodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' + encodeURIComponent(qrcodeText);
                
                var modalHtml = '<div class="modal fade" id="qrcodeModal" tabindex="-1" role="dialog">' +
                               '<div class="modal-dialog modal-sm" role="document">' +
                               '<div class="modal-content">' +
                               '<div class="modal-header">' +
                               '<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>' +
                               '<h4 class="modal-title">核销码二维码</h4>' +
                               '</div>' +
                               '<div class="modal-body text-center">' +
                               '<img src="' + largeQrcodeUrl + '" style="width: 200px; height: 200px; margin-bottom: 10px;" />' +
                               '<br><strong>核销码：' + verificationCode + '</strong>' +
                               '</div>' +
                               '<div class="modal-footer">' +
                               '<button type="button" class="btn btn-default" data-dismiss="modal">关闭</button>' +
                               '</div>' +
                               '</div>' +
                               '</div>' +
                               '</div>';
                
                // 移除已存在的模态框
                $('#qrcodeModal').remove();
                
                // 添加新的模态框并显示
                $('body').append(modalHtml);
                $('#qrcodeModal').modal('show');
            };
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
