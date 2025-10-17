/*
 * [废弃] 旧版设备奖品选择脚本 device_old.js
 * 请使用新版：backend/device-prize-selector.js（支持商家/供应商区分、价池过滤与右侧预览）
 * 此文件仅保留以防回退，不应在任何页面中引用。
 */
if (typeof console !== 'undefined' && console.warn) {
  console.warn('[废弃] 加载了 device_old.js，请改用 backend/device-prize-selector.js');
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
        loadLotteryAmounts: function(deviceId) {
            // 通过Ajax获取设备的抽奖金额数据
            $.ajax({
                url: 'device/getLotteryAmounts',
                type: 'GET',
                data: {id: deviceId},
                dataType: 'json',
                success: function(ret) {
                    console.log('获取抽奖金额返回:', ret);
                    if (ret.code === 1 && ret.data) {
                        Controller._initLotteryAmounts(ret.data);
                    } else {
                        Controller._initLotteryAmounts([]);
                    }
                },
                error: function(xhr, status, error) {
                    console.log('获取抽奖金额失败:', error);
                    Controller._initLotteryAmounts([]);
                }
            });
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
                    html += '<input type="hidden" name="row[lottery_amounts]['+item.id+'][prize_id]" value="'+item.prize_id+'" class="prize-id-input">';
                    html += '<input type="text" class="form-control prize-name-display" value="'+item.prize_name+'" readonly placeholder="点击选择奖品">';
                    html += '<span class="input-group-btn">';
                    html += '<button type="button" class="btn btn-info btn-selectpage" data-table="prize" data-field="prize_name" data-primary-key="id" data-source="prize/index" data-params=\'{"supplier_user_id":"'+$('#c-jiangpin_gongyingshang_id').val()+'"}\'>选择奖品</button>';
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
                    var prize_name = $item.find('.prize-name-display').val();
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
        // 打开奖品选择弹窗
        openPrizeSelector: function($btn, $item) {
            // 获取设备绑定的供应商和实体商家ID
            var supplierId = $('#c-jiangpin_gongyingshang_id').val();
            var merchantId = $('#c-shiti_shangjia_id').val();
            
            console.log('获取到的供应商ID:', supplierId);
            console.log('获取到的实体商家ID:', merchantId);
            
            // 创建弹窗HTML
            var modalHtml = '<div class="modal fade" id="prize-selector-modal" tabindex="-1">';
            modalHtml += '<div class="modal-dialog modal-lg">';
            modalHtml += '<div class="modal-content">';
            modalHtml += '<div class="modal-header">';
            modalHtml += '<button type="button" class="close" data-dismiss="modal">&times;</button>';
            modalHtml += '<h4 class="modal-title">选择奖品</h4>';
            modalHtml += '</div>';
            modalHtml += '<div class="modal-body">';
            modalHtml += '<ul class="nav nav-tabs" role="tablist">';
            modalHtml += '<li role="presentation" class="active"><a href="#supplier-prizes" data-toggle="tab">供应商奖品</a></li>';
            modalHtml += '<li role="presentation"><a href="#merchant-prizes" data-toggle="tab">实体商家奖品</a></li>';
            modalHtml += '</ul>';
            modalHtml += '<div class="tab-content" style="margin-top:15px;">';
            modalHtml += '<div role="tabpanel" class="tab-pane active" id="supplier-prizes">';
            modalHtml += '<div class="text-center"><i class="fa fa-spinner fa-spin"></i> 加载中...</div>';
            modalHtml += '</div>';
            modalHtml += '<div role="tabpanel" class="tab-pane" id="merchant-prizes">';
            modalHtml += '<div class="text-center"><i class="fa fa-spinner fa-spin"></i> 加载中...</div>';
            modalHtml += '</div>';
            modalHtml += '</div>';
            modalHtml += '</div>';
            modalHtml += '<div class="modal-footer">';
            modalHtml += '<button type="button" class="btn btn-default" data-dismiss="modal">取消</button>';
            modalHtml += '</div>';
            modalHtml += '</div>';
            modalHtml += '</div>';
            modalHtml += '</div>';
            
            // 移除已存在的弹窗
            $('#prize-selector-modal').remove();
            
            // 添加弹窗到页面
            $('body').append(modalHtml);
            
            // 显示弹窗
            $('#prize-selector-modal').modal('show');
            
            // 加载供应商奖品
            Controller.loadPrizeList('supplier', supplierId, function(prizes) {
                console.log('供应商奖品加载结果:', prizes);
                Controller.renderPrizeList('#supplier-prizes', prizes, 'supplier', $btn, $item);
            });
            
            // 加载实体商家奖品
            Controller.loadPrizeList('merchant', merchantId, function(prizes) {
                console.log('实体商家奖品加载结果:', prizes);
                Controller.renderPrizeList('#merchant-prizes', prizes, 'merchant', $btn, $item);
            });
        },
        // 加载奖品列表
        loadPrizeList: function(type, userId, callback) {
            var url = 'prize/index';
            var params = {
                filter: JSON.stringify({status: 1}),
                op: JSON.stringify({status: '='})
            };
            
            console.log('加载奖品列表 - 类型:', type, '用户ID:', userId);
            
            if (type === 'supplier' && userId) {
                params.filter = JSON.stringify({status: 1, supplier_user_id: userId});
                params.op = JSON.stringify({status: '=', supplier_user_id: '='});
            } else if (type === 'merchant' && userId) {
                // 实体商家的奖品筛选逻辑（根据你的业务逻辑调整）
                params.filter = JSON.stringify({status: 1, supplier_user_id: userId});
                params.op = JSON.stringify({status: '=', supplier_user_id: '='});
            }
            
            console.log('请求参数:', params);
            
            $.ajax({
                url: url,
                type: 'GET',
                data: params,
                dataType: 'json',
                success: function(ret) {
                    console.log('奖品列表API返回:', ret);
                    console.log('ret.code:', ret.code, 'ret.rows:', ret.rows, 'rows length:', ret.rows ? ret.rows.length : 0);
                    if (ret.rows && ret.rows.length > 0) {
                        console.log('返回奖品数据:', ret.rows.length, '个');
                        callback(ret.rows);
                    } else {
                        console.log('无奖品数据');
                        callback([]);
                    }
                },
                error: function(xhr, status, error) {
                    console.log('奖品列表API错误:', error);
                    callback([]);
                }
            });
        },
        // 渲染奖品列表
        renderPrizeList: function(container, prizes, type, $btn, $item) {
            var html = '';
            
            if (prizes.length === 0) {
                html = '<div class="text-center text-muted">暂无可用奖品</div>';
            } else {
                html += '<div class="row">';
                prizes.forEach(function(prize) {
                    html += '<div class="col-md-4 col-sm-6" style="margin-bottom:15px;">';
                    html += '<div class="panel panel-default prize-item" data-prize-id="'+prize.id+'" data-prize-name="'+prize.prize_name+'" data-prize-type="'+type+'">';
                    html += '<div class="panel-body text-center">';
                    if (prize.prize_image) {
                        html += '<img src="'+prize.prize_image+'" style="width:80px;height:80px;object-fit:cover;margin-bottom:10px;" class="img-thumbnail">';
                    }
                    html += '<h5>'+prize.prize_name+'</h5>';
                    html += '<button type="button" class="btn btn-primary btn-sm btn-select-this-prize">选择此奖品</button>';
                    html += '</div>';
                    html += '</div>';
                    html += '</div>';
                });
                html += '</div>';
            }
            
            $(container).html(html);
            
            // 绑定选择事件
            $(container).off('click', '.btn-select-this-prize').on('click', '.btn-select-this-prize', function() {
                var $prizeItem = $(this).closest('.prize-item');
                var prizeId = $prizeItem.data('prize-id');
                var prizeName = $prizeItem.data('prize-name');
                var prizeType = $prizeItem.data('prize-type');
                
                // 设置到对应的输入框
                $item.find('.prize-id-input').val(prizeId);
                $item.find('.prize-name-display').val(prizeName);
                
                // 更新类型提示
                var typeText = prizeType === 'supplier' ? '供应商奖品' : '实体商家奖品';
                $item.find('small.text-muted').remove();
                $item.find('.prize-name-display').parent().append('<small class="text-muted">类型：' + typeText + '</small>');
                
                // 关闭弹窗
                $('#prize-selector-modal').modal('hide');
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