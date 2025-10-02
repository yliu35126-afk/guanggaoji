define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {
    var Controller = {
        dashboard: function () {
            // 延迟加载所需的图表与组件
            require(['echarts', 'layer', 'bootstrap-datetimepicker', 'moment'], function (echarts, Layer, undefined2, moment) {
                var Config = window.Config || {};
                var moduleUrl = (Config.moduleurl || '/gWRGDVqZTd.php/admin');
                // 初始化日期输入（使用 bootstrap-datetimepicker）
                function initDatePickers() {
                    var startDefault = moment().subtract(7, 'days').format('YYYY-MM-DD');
                    var endDefault = moment().format('YYYY-MM-DD');
                    $('#start_date').val(startDefault);
                    $('#end_date').val(endDefault);
                    try {
                        $('#start_date').datetimepicker({
                            format: 'YYYY-MM-DD',
                            locale: 'zh-cn',
                            maxDate: moment()
                        });
                        $('#end_date').datetimepicker({
                            format: 'YYYY-MM-DD',
                            locale: 'zh-cn',
                            maxDate: moment()
                        });
                    } catch (e) {
                        console.warn('[dashboard] datetimepicker init failed:', e);
                    }
                }

                function loadDashboardData() {
                    var params = {
                        start_date: $('#start_date').val(),
                        end_date: $('#end_date').val()
                    };
                    $.post(moduleUrl + '/report/dashboard', params, function (res) {
                        if (res && res.code === 1) {
                            updateDashboard(res.data || {});
                        } else {
                            try { Layer && Layer.msg((res && res.msg) || '加载失败'); } catch (e) { console.error('加载失败', res); }
                        }
                    }, 'json').fail(function (xhr) {
                        console.error('[dashboard] request failed', xhr);
                        try { Layer && Layer.msg('请求失败'); } catch (e) {}
                    });
                }

                function updateDashboard(data) {
                    // 核心指标
                    try {
                        var summary = (data.order_stats && data.order_stats.summary) || {};
                        $('#total-orders').text(summary.total_orders || 0);
                        $('#total-amount').text('¥' + (summary.total_amount || 0));
                        $('#prize-rate').text((summary.prize_rate || 0) + '%');
                    } catch (e) { console.warn('[dashboard] update summary error', e); }

                    // 在线设备数
                    var onlineDevices = 0;
                    try {
                        var onlineStats = (data.device_usage && data.device_usage.device_online_stats) || [];
                        onlineDevices = onlineStats.filter(function (d) { return d.online_status === '在线'; }).length;
                    } catch (e) {}
                    $('#online-devices').text(onlineDevices);

                    // 图表与列表
                    updateOrderTrendChart((data.order_stats && data.order_stats.daily_stats) || []);
                    updatePrizeRateChart((data.prize_analysis && data.prize_analysis.hourly_prize_stats) || []);
                    updateDeviceRevenueChart((data.device_usage && data.device_usage.device_revenue_rank) || []);
                    updateProfitChart((data.profit_stats && data.profit_stats.profit_by_role) || []);
                    updateDeviceStatusList((data.device_usage && data.device_usage.device_online_stats) || []);
                    updateMonitorAlerts((data.monitor_stats && data.monitor_stats.recent_events) || []);
                }

                function updateOrderTrendChart(rows) {
                    var chart = echarts.init(document.getElementById('order-trend-chart'));
                    var option = {
                        tooltip: { trigger: 'axis' },
                        xAxis: { type: 'category', data: rows.map(function (r) { return r.date; }) },
                        yAxis: { type: 'value' },
                        series: [{
                            name: '订单数量',
                            type: 'line',
                            data: rows.map(function (r) { return r.order_count; }),
                            smooth: true,
                            itemStyle: { color: '#1890ff' }
                        }]
                    };
                    chart.setOption(option);
                }

                function updatePrizeRateChart(rows) {
                    var chart = echarts.init(document.getElementById('prize-rate-chart'));
                    var option = {
                        tooltip: { trigger: 'axis' },
                        xAxis: { type: 'category', data: rows.map(function (r) { return (r.hour + '时'); }) },
                        yAxis: { type: 'value', max: 100 },
                        series: [{
                            name: '中奖率',
                            type: 'bar',
                            data: rows.map(function (r) { return r.prize_rate; }),
                            itemStyle: { color: '#52c41a' }
                        }]
                    };
                    chart.setOption(option);
                }

                function updateDeviceRevenueChart(rows) {
                    var chart = echarts.init(document.getElementById('device-revenue-chart'));
                    var option = {
                        tooltip: { trigger: 'axis' },
                        xAxis: { type: 'value' },
                        yAxis: { type: 'category', data: rows.map(function (r) { return r.device_name; }) },
                        series: [{
                            name: '收入',
                            type: 'bar',
                            data: rows.map(function (r) { return r.revenue; }),
                            itemStyle: { color: '#faad14' }
                        }]
                    };
                    chart.setOption(option);
                }

                function updateProfitChart(rows) {
                    var chart = echarts.init(document.getElementById('profit-chart'));
                    var option = {
                        tooltip: { trigger: 'item' },
                        series: [{
                            name: '分润统计',
                            type: 'pie',
                            radius: '50%',
                            data: rows.map(function (r) { return { name: r.profit_role, value: r.total_profit }; })
                        }]
                    };
                    chart.setOption(option);
                }

                function updateDeviceStatusList(devices) {
                    var html = '';
                    devices.forEach(function (device) {
                        var statusClass = 'status-offline';
                        if (device.online_status === '在线') statusClass = 'status-online';
                        else if (device.online_status === '不稳定') statusClass = 'status-unstable';
                        html += '<div style="padding: 8px; border-bottom: 1px solid #f0f0f0;">';
                        html += '<span class="device-status ' + statusClass + '"></span>';
                        html += '<strong>' + (device.name || '') + '</strong> (' + (device.device_id || '') + ')';
                        html += '<span style="float: right; color: #666;">' + (device.online_status || '') + '</span>';
                        html += '</div>';
                    });
                    $('#device-status-list').html(html || '<div style="text-align: center; color: #999;">暂无设备数据</div>');
                }

                function updateMonitorAlerts(events) {
                    var html = '';
                    events.slice(0, 5).forEach(function (event) {
                        var time = (event.createtime ? new Date(event.createtime * 1000).toLocaleString() : '');
                        html += '<div class="alert-item">';
                        html += '<strong>' + (event.title || '') + '</strong><br>';
                        html += '<small>' + (event.content || '') + '</small>';
                        html += '<div style="text-align: right; margin-top: 5px;">';
                        html += '<small>' + time + '</small>';
                        html += '</div>';
                        html += '</div>';
                    });
                    $('#monitor-alerts').html(html || '<div style="text-align: center; color: #999;">暂无告警信息</div>');
                }

                // 事件绑定
                $('#btn-search').off('click').on('click', function () { loadDashboardData(); });
                $('#btn-refresh').off('click').on('click', function () { loadDashboardData(); });

                // 初始化与自动刷新
                initDatePickers();
                loadDashboardData();
                setInterval(loadDashboardData, 5 * 60 * 1000);
            });
        }
    };
    return Controller;
});