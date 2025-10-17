/*
 * [废弃] 旧版设备奖品选择脚本 device_clean.js
 * 请使用新版：backend/device-prize-selector.js（支持商家/供应商区分、价池过滤与右侧预览）
 * 此文件仅保留以防回退，不应在任何页面中引用。
 */
if (typeof console !== 'undefined' && console.warn) {
  console.warn('[废弃] 加载了 device_clean.js，请改用 backend/device-prize-selector.js');
}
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
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        add: function () {
            Controller._initLotteryAmounts([]);
            Controller.api.bindevent();
        },
        edit: function () {
            // 从隐藏字段获取抽奖金额数据
            var lotteryAmountsJson = $('#lottery-amounts-data').val() || '[]';
            console.log('从隐藏字段获取JSON:', lotteryAmountsJson);
            
            try {
                var lotteryAmounts = JSON.parse(lotteryAmountsJson);
                console.log('解析后的抽奖金额数据:', lotteryAmounts);
                Controller._initLotteryAmounts(lotteryAmounts);
            } catch (e) {
                console.log('解析JSON失败:', e);
                Controller._initLotteryAmounts([]);
            }
            
            Controller.api.bindevent();
        },
        _initLotteryAmounts: function (defaultList) {
            console.log('_initLotteryAmounts 被调用，参数:', defaultList);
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
                console.log('render 被调用，参数:', list);
                var html = '';
                if (!list || !list.length) {
                    list = [{id: nextId++, amount: '', prize_id: '', prize_name: '', prize_type: ''}];
                }
                
                for (var i = 0; i < list.length; i++) {
                    var item = list[i];
                    // 确保item有必要的属性
                    if (typeof item === 'string' || typeof item === 'number') {
                        item = {id: nextId++, amount: item.toString(), prize_id: '', prize_name: '', prize_type: ''};
                        list[i] = item;
                    }
                    if (!item.id) {
                        item.id = nextId++;
                    }
                    if (!item.prize_id) item.prize_id = '';
                    if (!item.prize_name) item.prize_name = '';
                    if (!item.prize_type) item.prize_type = '';
                    
                    html += '<div class="panel panel-default lottery-amount-item" style="margin-bottom:10px;" data-id="'+item.id+'">';
                    html += '<div class="panel-body">';
                    html += '<div class="row">';
                    html += '<div class="col-md-3">';
                    html += '<label>抽奖金额</label>';
                    html += '<input type="number" step="0.01" min="0.01" class="form-control" name="row[lottery_amounts]['+item.id+'][amount]" value="'+item.amount+'" placeholder="请输入金额">';
                    html += '</div>';
                    html += '<div class="col-md-6">';
                    html += '<label>绑定奖品</label>';
                    html += '<div class="input-group">';
                    html += '<input type="hidden" name="row[lottery_amounts]['+item.id+'][prize_id]" value="'+item.prize_id+'" class="prize-id-input" data-source="prize/index" data-field="prize_name">';
                    html += '<input type="text" class="form-control prize-name-display" name="row[lottery_amounts]['+item.id+'][prize_name]" value="'+item.prize_name+'" readonly placeholder="点击选择奖品">';
                    html += '<span class="input-group-btn">';
                    html += '<button type="button" class="btn btn-info btn-selectpage" data-table="prize" data-field="prize_name" data-primary-key="id" data-source="prize/index" data-params=\'{"supplier_user_id":""}\' data-multiple="false">选择奖品</button>';
                    html += '</span>';
                    html += '</div>';
                    if (item.prize_type) {
                        html += '<small class="text-muted">类型：' + (item.prize_type === 'supplier' ? '供应商奖品' : '实体商家奖品') + '</small>';
                    }
                    html += '</div>';
                    html += '<div class="col-md-3">';
                    html += '<label>&nbsp;</label>';
                    html += '<div>';
                    html += '<button class="btn btn-danger btn-remove-amount" type="button" style="margin-top:5px;"><i class="fa fa-minus"></i> 删除</button>';
                    html += '</div>';
                    html += '</div>';
                    html += '</div>';
                    html += '</div>';
                    html += '</div>';
                }
                $list.html(html);
                console.log('生成的HTML:', html);
                
                // 重新绑定selectpage
                Controller.bindSelectPage();
            }
            
            // 初始化渲染
            render(defaultList);
            
            // 添加商品按钮事件
            $('#btn-add-amount').off('click').on('click', function(){
                var list = [];
                $list.find('.lottery-amount-item').each(function(){
                    var $item = $(this);
                    var id = $item.attr('data-id');
                    var amount = $item.find('input[name$="[amount]"]').val();
                    var prize_id = $item.find('input[name$="[prize_id]"]').val();
                    var prize_name = $item.find('input[name$="[prize_name]"]').val();
                    var prize_type = $item.find('small:contains("类型")').text().includes('供应商') ? 'supplier' : 'merchant';
                    
                    list.push({
                        id: parseInt(id), 
                        amount: amount, 
                        prize_id: prize_id, 
                        prize_name: prize_name,
                        prize_type: prize_type
                    });
                });
                list.push({id: nextId++, amount: '', prize_id: '', prize_name: '', prize_type: ''});
                render(list);
            });
            
            // 删除商品按钮事件
            $list.off('click', '.btn-remove-amount').on('click', '.btn-remove-amount', function(){
                $(this).closest('.lottery-amount-item').remove();
            });
        },
        // 绑定SelectPage组件
        bindSelectPage: function() {
            // 获取供应商ID，用于过滤奖品
            var supplierId = $('#c-jiangpin_gongyingshang_id').val() || '';
            
            $('.btn-selectpage').each(function() {
                var $btn = $(this);
                var $item = $btn.closest('.lottery-amount-item');
                var $prizeId = $item.find('.prize-id-input');
                var $prizeName = $item.find('.prize-name-display');
                
                // 设置过滤参数
                $btn.attr('data-params', '{"supplier_user_id":"' + supplierId + '"}');
                
                // 绑定selectpage事件
                $btn.off('click').on('click', function() {
                    Fast.api.open("prize/index?dialog=1&multiple=false&supplier_user_id=" + supplierId, "选择奖品", {
                        callback: function(data) {
                            if (data && data.length > 0) {
                                var prize = data[0];
                                $prizeId.val(prize.id);
                                $prizeName.val(prize.prize_name);
                                
                                // 判断是否为供应商奖品
                                var prizeType = prize.supplier_user_id == supplierId ? 'supplier' : 'merchant';
                                var typeText = prizeType === 'supplier' ? '供应商奖品' : '实体商家奖品';
                                
                                // 更新类型提示
                                $item.find('small.text-muted').remove();
                                $prizeName.parent().append('<small class="text-muted">类型：' + typeText + '</small>');
                            }
                        }
                    });
                });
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
            
            // 更新页面上的统计信息
            $('.online-count').text(onlineCount);
            $('.offline-count').text(offlineCount);
            $('.total-count').text(totalCount);
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    return Controller;
});