define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格
            var table = $("#table");
            
            // 初始化Bootstrap Table
            table.bootstrapTable({
                url: 'orderstatus/index',
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('ID'), width: 80, sortable: true},
                        {field: 'order_no', title: __('订单号'), width: 150, operate: 'LIKE'},
                        {field: 'username', title: __('用户'), width: 120, operate: 'LIKE'},
                        {field: 'device_name', title: __('设备'), width: 120, operate: 'LIKE'},
                        {field: 'prize_name', title: __('奖品'), width: 120, operate: 'LIKE'},
                        {field: 'order_status_text', title: __('订单状态'), width: 100, searchList: {"0": "待处理", "1": "处理中", "2": "已完成", "3": "已取消", "4": "已退款"}},
                        {field: 'pay_status_text', title: __('支付状态'), width: 100, searchList: {"pending": "待支付", "paid": "已支付", "cancelled": "已取消", "refunded": "已退款"}},
                        {field: 'actual_status_text', title: __('实际状态'), width: 100},
                        {field: 'createtime', title: __('创建时间'), width: 160, operate: 'RANGE', addclass: 'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'updatetime', title: __('更新时间'), width: 160, operate: 'RANGE', addclass: 'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);

            // 批量更新按钮事件
            $(document).on('click', '#btn-batch-update', function () {
                var ids = Table.api.selectedids(table);
                if (ids.length === 0) {
                    Toastr.error(__('Please select at least one record'));
                    return false;
                }
                Controller.batchUpdate(ids);
            });

            // 状态统计按钮事件
            $(document).on('click', '#btn-statistics', function () {
                Fast.api.open('orderstatus/statistics', __('状态统计'), {
                    area: ['90%', '90%']
                });
            });

            // 修复不一致按钮事件
            $(document).on('click', '#btn-fix-inconsistency', function () {
                Fast.api.open('orderstatus/fixinconsistency', __('修复状态不一致'), {
                    area: ['90%', '90%']
                });
            });

            // 查看历史按钮事件
            $(document).on('click', '.btn-history', function () {
                var orderId = $(this).data('id');
                Fast.api.open('orderstatus/history?order_id=' + orderId, __('状态变更历史'), {
                    area: ['90%', '90%']
                });
            });
        },

        batchUpdate: function (ids) {
            var html = `
                <form id="batch-update-form" class="form-horizontal">
                    <div class="form-group">
                        <label class="control-label col-xs-12 col-sm-2">选中订单:</label>
                        <div class="col-xs-12 col-sm-8">
                            <div class="well well-sm">${ids.length} 个订单</div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-xs-12 col-sm-2">新订单状态:</label>
                        <div class="col-xs-12 col-sm-8">
                            <select name="new_order_status" class="form-control">
                                <option value="">不修改</option>
                                <option value="0">待处理</option>
                                <option value="1">处理中</option>
                                <option value="2">已完成</option>
                                <option value="3">已取消</option>
                                <option value="4">已退款</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-xs-12 col-sm-2">新支付状态:</label>
                        <div class="col-xs-12 col-sm-8">
                            <select name="new_pay_status" class="form-control">
                                <option value="">不修改</option>
                                <option value="pending">待支付</option>
                                <option value="paid">已支付</option>
                                <option value="cancelled">已取消</option>
                                <option value="refunded">已退款</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="control-label col-xs-12 col-sm-2">更新原因:</label>
                        <div class="col-xs-12 col-sm-8">
                            <textarea name="reason" class="form-control" rows="4" placeholder="请输入状态更新的原因（必填）" required></textarea>
                        </div>
                    </div>
                    <input type="hidden" name="order_ids" value="${ids.join(',')}">
                </form>
            `;

            Layer.open({
                type: 1,
                title: '批量更新订单状态',
                content: html,
                area: ['600px', '500px'],
                btn: ['确认更新', '取消'],
                yes: function (index, layero) {
                    var form = layero.find('#batch-update-form');
                    var data = form.serialize();
                    
                    // 验证至少选择一个状态
                    var newOrderStatus = form.find('[name="new_order_status"]').val();
                    var newPayStatus = form.find('[name="new_pay_status"]').val();
                    var reason = form.find('[name="reason"]').val();
                    
                    if (!newOrderStatus && !newPayStatus) {
                        Toastr.error('请至少选择一个状态进行更新');
                        return false;
                    }
                    
                    if (!reason.trim()) {
                        Toastr.error('请填写更新原因');
                        return false;
                    }

                    Fast.api.ajax({
                        url: 'orderstatus/batchUpdate',
                        data: data,
                        type: 'POST'
                    }, function (data, ret) {
                        Layer.close(index);
                        Toastr.success(__('Operation completed'));
                        $("#table").bootstrapTable('refresh');
                    });
                }
            });
        },

        statistics: function () {
            // 加载统计数据
            Controller.loadStatistics();

            // 刷新按钮事件
            $(document).on('click', '#refreshStatsBtn', function () {
                Controller.loadStatistics();
            });

            // 时间范围选择事件
            $(document).on('change', '#timeRangeSelect', function () {
                var value = $(this).val();
                if (value === 'custom') {
                    $('#customDateRange').show();
                } else {
                    $('#customDateRange').hide();
                }
            });

            // 查询时间范围统计
            $(document).on('click', '#queryTimeRangeBtn', function () {
                Controller.loadTimeRangeStatistics();
            });
        },

        loadStatistics: function () {
            Fast.api.ajax({
                url: 'orderstatus/statistics',
                type: 'GET'
            }, function (data, ret) {
                if (ret.code === 1) {
                    var stats = ret.data;
                    
                    // 更新概览统计
                    $('#totalOrders').text(stats.total_count || 0);
                    $('#pendingOrders').text(stats.order_status_counts['0'] || 0);
                    $('#processingOrders').text(stats.order_status_counts['1'] || 0);
                    $('#completedOrders').text(stats.order_status_counts['2'] || 0);
                    $('#cancelledOrders').text(stats.order_status_counts['3'] || 0);
                    $('#refundedOrders').text(stats.order_status_counts['4'] || 0);
                    
                    // 更新支付状态统计
                    $('#pendingPayment').text(stats.pay_status_counts['pending'] || 0);
                    $('#paidPayment').text(stats.pay_status_counts['paid'] || 0);
                    $('#cancelledPayment').text(stats.pay_status_counts['cancelled'] || 0);
                    $('#refundedPayment').text(stats.pay_status_counts['refunded'] || 0);
                    
                    // 更新详细统计表格
                    Controller.updateDetailTables(stats);
                    
                    // 绘制图表
                    Controller.drawStatusChart(stats);
                }
            });
        },

        updateDetailTables: function (stats) {
            var orderStatusNames = {
                '0': '待处理',
                '1': '处理中',
                '2': '已完成',
                '3': '已取消',
                '4': '已退款'
            };
            
            var payStatusNames = {
                'pending': '待支付',
                'paid': '已支付',
                'cancelled': '已取消',
                'refunded': '已退款'
            };
            
            // 订单状态详细表格
            var orderTableHtml = '';
            for (var status in stats.order_status_counts) {
                var count = stats.order_status_counts[status];
                var percentage = stats.total_count > 0 ? ((count / stats.total_count) * 100).toFixed(1) : 0;
                orderTableHtml += `
                    <tr>
                        <td>${orderStatusNames[status] || status}</td>
                        <td>${count}</td>
                        <td>${percentage}%</td>
                    </tr>
                `;
            }
            $('#orderStatusDetailTable').html(orderTableHtml);
            
            // 支付状态详细表格
            var payTableHtml = '';
            for (var status in stats.pay_status_counts) {
                var count = stats.pay_status_counts[status];
                var percentage = stats.total_count > 0 ? ((count / stats.total_count) * 100).toFixed(1) : 0;
                payTableHtml += `
                    <tr>
                        <td>${payStatusNames[status] || status}</td>
                        <td>${count}</td>
                        <td>${percentage}%</td>
                    </tr>
                `;
            }
            $('#payStatusDetailTable').html(payTableHtml);
        },

        drawStatusChart: function (stats) {
            var ctx = document.getElementById('statusChart').getContext('2d');
            
            var labels = [];
            var data = [];
            var colors = ['#f39c12', '#e67e22', '#27ae60', '#e74c3c', '#9b59b6'];
            
            var orderStatusNames = {
                '0': '待处理',
                '1': '处理中',
                '2': '已完成',
                '3': '已取消',
                '4': '已退款'
            };
            
            var i = 0;
            for (var status in stats.order_status_counts) {
                labels.push(orderStatusNames[status] || status);
                data.push(stats.order_status_counts[status]);
                i++;
            }
            
            new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: labels,
                    datasets: [{
                        data: data,
                        backgroundColor: colors
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false
                }
            });
        },

        fixInconsistency: function () {
            // 检查不一致按钮事件
            $(document).on('click', '#checkInconsistencyBtn', function () {
                Controller.checkInconsistency();
            });

            // 修复所有不一致按钮事件
            $(document).on('click', '#fixAllInconsistencyBtn', function () {
                Controller.fixAllInconsistency();
            });

            // 修复选中项按钮事件
            $(document).on('click', '#fixSelectedBtn', function () {
                Controller.fixSelectedInconsistency();
            });

            // 全选/取消全选
            $(document).on('change', '#selectAllInconsistent', function () {
                var checked = $(this).prop('checked');
                $('.inconsistent-checkbox').prop('checked', checked);
                Controller.updateSelectedCount();
            });

            // 单选框变化
            $(document).on('change', '.inconsistent-checkbox', function () {
                Controller.updateSelectedCount();
            });

            // 刷新历史记录
            $(document).on('click', '#refreshHistoryBtn', function () {
                Controller.loadFixHistory();
            });

            // 初始加载历史记录
            Controller.loadFixHistory();
        },

        checkInconsistency: function () {
            $('#checkInconsistencyBtn').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 检查中...');
            
            Fast.api.ajax({
                url: 'orderstatus/fixInconsistency',
                type: 'GET'
            }, function (data, ret) {
                $('#checkInconsistencyBtn').prop('disabled', false).html('<i class="fa fa-search"></i> 检查状态不一致');
                
                if (ret.code === 1) {
                    var inconsistentOrders = ret.data.inconsistent_orders || [];
                    
                    if (inconsistentOrders.length === 0) {
                        $('#noInconsistencyAlert').show();
                        $('#inconsistencyResults').hide();
                        $('#fixAllInconsistencyBtn, #exportInconsistencyBtn').prop('disabled', true);
                    } else {
                        $('#noInconsistencyAlert').hide();
                        $('#inconsistencyResults').show();
                        $('#fixAllInconsistencyBtn, #exportInconsistencyBtn').prop('disabled', false);
                        
                        Controller.renderInconsistencyTable(inconsistentOrders);
                    }
                    
                    $('#inconsistentCount').text(inconsistentOrders.length);
                    $('#checkResultPanel').show();
                }
            });
        },

        renderInconsistencyTable: function (orders) {
            var html = '';
            orders.forEach(function (order) {
                html += `
                    <tr>
                        <td><input type="checkbox" class="inconsistent-checkbox" value="${order.id}"></td>
                        <td>${order.id}</td>
                        <td>${order.order_no}</td>
                        <td>${order.username}</td>
                        <td>${order.current_order_status_text}</td>
                        <td>${order.current_pay_status_text}</td>
                        <td>${order.suggested_order_status_text}</td>
                        <td>${order.suggested_pay_status_text}</td>
                        <td>${order.inconsistency_reason}</td>
                        <td>
                            <button type="button" class="btn btn-xs btn-success fix-single-btn" data-id="${order.id}">
                                <i class="fa fa-wrench"></i> 修复
                            </button>
                        </td>
                    </tr>
                `;
            });
            $('#inconsistencyTableBody').html(html);
        },

        updateSelectedCount: function () {
            var count = $('.inconsistent-checkbox:checked').length;
            $('#selectedInconsistentCount').text(count);
            $('#fixSelectedBtn, #ignoreSelectedBtn').prop('disabled', count === 0);
        },

        history: function () {
            // 搜索表单提交事件
            $(document).on('submit', '#historySearchForm', function (e) {
                e.preventDefault();
                Controller.searchHistory();
            });

            // 重置搜索按钮事件
            $(document).on('click', '#resetSearchBtn', function () {
                $('#historySearchForm')[0].reset();
                $('#historyTableBody').html('<tr><td colspan="11" class="text-center text-muted">请输入查询条件进行搜索</td></tr>');
                $('#historyCount').text('0');
            });

            // 查看详情按钮事件
            $(document).on('click', '.view-detail-btn', function () {
                var orderId = $(this).data('order-id');
                Controller.showOrderDetail(orderId);
            });

            // 查看变更详情按钮事件
            $(document).on('click', '.view-change-detail-btn', function () {
                var logId = $(this).data('log-id');
                Controller.showChangeDetail(logId);
            });

            // 显示时间线按钮事件
            $(document).on('click', '.show-timeline-btn', function () {
                var orderId = $(this).data('order-id');
                Controller.showTimeline(orderId);
            });

            // 关闭面板按钮事件
            $(document).on('click', '#closeOrderDetailBtn', function () {
                $('#orderDetailPanel').hide();
            });

            $(document).on('click', '#closeTimelineBtn', function () {
                $('#timelinePanel').hide();
            });
        },

        searchHistory: function () {
            var formData = $('#historySearchForm').serialize();
            
            Fast.api.ajax({
                url: 'orderstatus/history',
                data: formData,
                type: 'GET'
            }, function (data, ret) {
                if (ret.code === 1) {
                    var history = ret.data.history || [];
                    // 缓存本次查询的历史记录，供详情弹窗使用
                    Controller._lastHistory = history;
                    Controller.renderHistoryTable(history);
                    $('#historyCount').text(history.length);
                }
            });
        },

        renderHistoryTable: function (history) {
            if (history.length === 0) {
                $('#historyTableBody').html('<tr><td colspan="11" class="text-center text-muted">未找到相关记录</td></tr>');
                return;
            }
            
            var html = '';
            history.forEach(function (item) {
                html += `
                    <tr>
                        <td>${item.change_time}</td>
                        <td>${item.order_id}</td>
                        <td>${item.order_no}</td>
                        <td>${item.username}</td>
                        <td>${item.old_order_status_text}</td>
                        <td>${item.new_order_status_text}</td>
                        <td>${item.old_pay_status_text}</td>
                        <td>${item.new_pay_status_text}</td>
                        <td title="${item.reason}">${item.reason.length > 20 ? item.reason.substring(0, 20) + '...' : item.reason}</td>
                        <td>${item.operator_name}</td>
                        <td>
                            <button type="button" class="btn btn-xs btn-info view-change-detail-btn" data-log-id="${item.id}">
                                <i class="fa fa-eye"></i>
                            </button>
                        </td>
                    </tr>
                `;
            });
            $('#historyTableBody').html(html);
        },

        // 展示变更详情弹窗（包含 IP 归属地）
        showChangeDetail: function (logId) {
            var list = Controller._lastHistory || [];
            var item = null;
            for (var i = 0; i < list.length; i++) {
                if (String(list[i].id) === String(logId)) {
                    item = list[i];
                    break;
                }
            }
            if (!item) {
                Toastr.error('未找到该变更记录');
                return;
            }

            $('#modalChangeTime').text(item.change_time || item.createtime_text || '-');
            $('#modalOperator').text(item.operator_name || '-');
            $('#modalOperatorType').text(item.operator_type || '-');
            $('#modalIpAddress').text(item.ip_address || '-');
            $('#modalUserAgent').text(item.user_agent || '-');
            $('#modalOldOrderStatus').text(item.old_order_status_text || '-');
            $('#modalNewOrderStatus').text(item.new_order_status_text || '-');
            $('#modalOldPayStatus').text(item.old_pay_status_text || '-');
            $('#modalNewPayStatus').text(item.new_pay_status_text || '-');
            $('#modalChangeReason').text(item.reason || '-');
            $('#modalIpLocation').text(item.ip_location || '-');

            $('#changeDetailModal').modal('show');
        }
    };

    return Controller;
});