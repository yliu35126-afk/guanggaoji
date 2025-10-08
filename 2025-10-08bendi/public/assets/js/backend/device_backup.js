define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
        // 初始化表格参数配置
        Table.api.init({
            extend: {
                index_url: 'device/index' + location.search,
                add_url: 'device/add',
                edit_url: 'device/edit',
                del_url: 'device/del',
                multi_url: 'device/multi',
                import_url: 'device/import',
                detail_url: 'device/detail',
                table: 'device',
            }
        });            var table = $("#table");

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                onLoadSuccess: function(data) {
                    // 更新统计信息
                    Controller.updateStats(data.rows);
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id')},
                        {field: 'device_id', title: __('Device_id'), operate: 'LIKE'},
                        {field: 'is_online', title: '在线状态', operate: false, formatter: function(value, row, index) {
                            if (row.is_online == 1) {
                                var statusClass = row.heartbeat_status == 'healthy' ? 'success' : 'warning';
                                var statusText = row.heartbeat_status == 'healthy' ? '在线' : '心跳异常';
                                return '<span class="label label-' + statusClass + '">' + statusText + '</span>';
                            } else {
                                return '<span class="label label-danger">离线</span>';
                            }
                        }},
                        {field: 'last_heartbeat', title: '最后心跳', operate: false, formatter: function(value, row, index) {
                            if (row.last_heartbeat) {
                                var date = new Date(row.last_heartbeat);
                                return date.toLocaleString('zh-CN');
                            }
                            return '-';
                        }},
                        {field: 'createtime', title: __('Createtime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'updatetime', title: __('Updatetime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, 
                            buttons: [
                                {
                                    name: 'detail',
                                    title: '设备详情',
                                    classname: 'btn btn-xs btn-info btn-dialog',
                                    icon: 'fa fa-info-circle',
                                    url: $.fn.bootstrapTable.defaults.extend.detail_url
                                }
                            ],
                            formatter: Table.api.formatter.operate
                        }
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
            
            // 添加自动刷新功能（每30秒刷新一次）
            var autoRefreshInterval = setInterval(function() {
                table.bootstrapTable('refresh');
            }, 30000);
            
            // 页面离开时清除定时器
            $(window).on('beforeunload', function() {
                if (autoRefreshInterval) {
                    clearInterval(autoRefreshInterval);
                }
            });
            
            // 添加手动刷新按钮事件
            $(document).on('click', '.btn-refresh', function() {
                table.bootstrapTable('refresh');
                Toastr.success('数据已刷新');
            });
        },
        add: function () {
            console.log('Device add method called');
            Controller._initLotteryAmounts([]);
            Controller.api.bindevent();
        },
        edit: function () {
            Controller.api.bindevent();
            
            var defaultList = [];
            
            // 从隐藏字段获取金额数据
            var $hiddenInput = $('#lottery-amounts-data');
            if ($hiddenInput.length) {
                // 从数据库获取设备信息，包含lottery_amounts
                var deviceId = $('input[name="row[id]"]').val();
                if (deviceId) {
                    // 通过Ajax获取设备的抽奖金额数据
                    $.ajax({
                        url: 'device/getLotteryAmounts',
                        type: 'GET',
                        data: {id: deviceId},
                        dataType: 'json',
                        success: function(ret) {
                            if (ret.code === 1 && ret.data) {
                                Controller._initLotteryAmounts(ret.data);
                            } else {
                                Controller._initLotteryAmounts([]);
                            }
                        },
                        error: function() {
                            Controller._initLotteryAmounts([]);
                        }
                    });
                } else {
                    Controller._initLotteryAmounts([]);
                }
            } else {
                Controller._initLotteryAmounts([]);
            }
        },
        _initLotteryAmounts: function (defaultList) {
            console.log('Initializing lottery amounts with:', defaultList);
            var $list = $('#lottery-amounts-list');
            var nextId = 1;
            
            // 计算下一个ID
            if (defaultList && defaultList.length > 0) {
                defaultList.forEach(function(item) {
                    if (item.id && item.id >= nextId) {
                        nextId = item.id + 1;
                    }
                });
            }
            
            function render(list) {
                console.log('Rendering lottery amounts:', list);
                var html = '';
                if (!list || !list.length) {
                    list = [{id: nextId++, amount: ''}];
                }
                
                for (var i = 0; i < list.length; i++) {
                    var item = list[i];
                    // 确保item有id和amount属性
                    if (typeof item === 'string' || typeof item === 'number') {
                        item = {id: nextId++, amount: item.toString()};
                        list[i] = item;
                    }
                    if (!item.id) {
                        item.id = nextId++;
                    }
                    
                    html += '<div class="input-group lottery-amount-item" style="margin-bottom:5px;" data-id="'+item.id+'">';
                    html += '<input type="number" step="0.01" min="0.01" class="form-control" name="row[lottery_amounts]['+item.id+']" value="'+item.amount+'" placeholder="请输入金额">';
                    html += '<span class="input-group-btn">';
                    html += '<button class="btn btn-danger btn-remove-amount" type="button"><i class="fa fa-minus"></i></button>';
                    html += '</span>';
                    html += '</div>';
                }
                $list.html(html);
                console.log('Generated HTML:', html);
            }
            
            // 初始化渲染
            render(defaultList);
            
            // 添加金额按钮事件
            $('#btn-add-amount').off('click').on('click', function(){
                var list = [];
                $list.find('.lottery-amount-item').each(function(){
                    var $input = $(this).find('input');
                    var val = $input.val();
                    var id = $(this).attr('data-id');
                    if (val) {
                        list.push({id: parseInt(id), amount: val});
                    }
                });
                list.push({id: nextId++, amount: ''});
                render(list);
            });
            
            // 删除金额按钮事件
            $list.off('click', '.btn-remove-amount').on('click', '.btn-remove-amount', function(){
                if ($list.find('.lottery-amount-item').length <= 1) {
                    Layer.msg('至少保留一个金额项');
                    return;
                }
                
                var list = [];
                $list.find('.lottery-amount-item').each(function(){
                    if (this !== $(this).closest('.lottery-amount-item')[0]) {
                        var $input = $(this).find('input');
                        var val = $input.val();
                        var id = $(this).attr('data-id');
                        if (val) {
                            list.push({id: parseInt(id), amount: val});
                        }
                    }
                });
                
                $(this).closest('.lottery-amount-item').remove();
            });
        },
            
            // 删除金额按钮事件
            $list.off('click', '.btn-remove-amount').on('click', '.btn-remove-amount', function(){
                var $item = $(this).closest('.lottery-amount-item');
                // 如果只剩一个输入框，则清空而不删除
                if ($list.find('.lottery-amount-item').length <= 1) {
                    $item.find('input').val('');
                } else {
                    $item.remove();
                }
            });
        },
        // 更新统计信息
        updateStats: function(rows) {
            var onlineCount = 0;
            var offlineCount = 0;
            var totalCount = rows.length;
            
            rows.forEach(function(row) {
                if (row.is_online == 1) {
                    onlineCount++;
                } else {
                    offlineCount++;
                }
            });
            
            $('#online-count').text(onlineCount);
            $('#offline-count').text(offlineCount);
            $('#total-count').text(totalCount);
            $('#last-update').text(new Date().toLocaleString('zh-CN'));
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    return Controller;
});
