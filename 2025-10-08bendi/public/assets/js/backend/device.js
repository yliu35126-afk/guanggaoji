// Cache cleared at: 2025-10-12 18:33:09
define(['jquery', 'bootstrap', 'backend', 'table', 'form', 'backend/device-prize-selector'], function ($, undefined, Backend, Table, Form, DevicePrizeSelector) {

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
        });

        var table = $("#table");

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                sidePagination: 'server',
                // 统一兼容后端返回：支持 {code,msg,data:{total,rows}} 或 {total,rows}
                responseHandler: function(res) {
                    try {
                        // 已是对象
                        if (res && res.code === 1 && res.data) {
                            return { total: res.data.total || 0, rows: res.data.rows || [] };
                        }
                        if (res && (typeof res.total !== 'undefined' || typeof res.rows !== 'undefined')) {
                            return res;
                        }
                    } catch (e) {}
                    // 兜底：返回空数据，避免“未知的数据格式”报错
                    return { total: 0, rows: [] };
                },
                onLoadSuccess: function(data) {
                    // 更新统计信息
                    Controller.updateStats(data.rows);
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id')},
                        {field: 'device_id', title: __('Device_id'), operate: 'LIKE'},
                        {field: 'province_name', title: '省份', operate: 'LIKE', formatter: function(value, row, index) {
                            return value || '-';
                        }},
                        {field: 'city_name', title: '城市', operate: 'LIKE', formatter: function(value, row, index) {
                            return value || '-';
                        }},
                        {field: 'district_name', title: '区县', operate: 'LIKE', formatter: function(value, row, index) {
                            return value || '-';
                        }},
                        // 备注列：关闭搜索，避免在无该字段时触发SQL错误
                        {field: 'remark', title: '备注', operate: false, formatter: function(value, row, index) {
                            var safeText = (value && value.length) ? $('<div/>').text(value).html() : '-';
                            var valAttr = (value || '').replace(/"/g, '&quot;');
                            return '<span class="editable-remark" style="cursor:pointer;" data-id="' + row.id + '" data-index="' + index + '" data-value="' + valAttr + '">' + safeText + '</span>';
                        }},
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
                            var v = value || row.last_heartbeat;
                            if (v) {
                                try {
                                    // 兼容 'YYYY-MM-DD HH:mm:ss' 在部分浏览器的解析问题
                                    var parsed = new Date(String(v).replace(/-/g, '/'));
                                    if (!isNaN(parsed.getTime())) {
                                        return parsed.toLocaleString('zh-CN');
                                    }
                                } catch (e) {}
                                // 解析失败则直接回显原始字符串
                                return v;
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
            
            // 设置添加和编辑按钮弹窗尺寸
            $(".btn-add").data("area", ["2000px", "1000px"]);
            table.on('post-body.bs.table', function (e, settings, json, xhr) {
                $(".btn-editone").data("area", ["2000px", "1000px"]);
                // 设备详情弹窗尺寸（确保能正常显示）
                $(".btn-dialog").each(function(){
                    var $btn = $(this);
                    var url = $btn.attr('href') || $btn.data('url') || '';
                    if (url && url.indexOf('device/detail') !== -1) {
                        $btn.data('area', ["2000px", "1000px"]);
                    }
                });
            });

            // 备注行内编辑：点击备注单元格弹出输入框并保存（使用文档级委托，避免BootstrapTable包装导致事件不达）
            $(document).off('click.edit.remark').on('click.edit.remark', '.editable-remark', function() {
                var $target = $(this);
                var id = parseInt($target.data('id'), 10) || 0;
                var index = parseInt($target.data('index'), 10);
                var oldVal = $target.data('value') || '';
                if (!id) return;
                Layer.prompt({ title: '编辑备注', formType: 2, value: oldVal }, function(val, idx){
                    Layer.close(idx);
                    // 使用编辑接口，仅更新 remark 字段
                    Fast.api.ajax({
                        url: Fast.api.fixurl('device/edit/ids/' + id),
                        data: { 'row[remark]': val },
                        method: 'post'
                    }, function(){
                        Toastr.success('备注已更新');
                        // 更新当前行的显示值
                        try {
                            table.bootstrapTable('updateCell', { index: index, field: 'remark', value: val });
                        } catch (e) {
                            table.bootstrapTable('refresh');
                        }
                        return false;
                    }, function(err){
                        Toastr.error((err && err.msg) ? err.msg : '更新失败');
                        return false;
                    });
                });
            });
            
            // 初始化WebSocket连接
            Controller.initWebSocket();
            
            // 绑定刷新按钮事件
            $('.btn-refresh').off('click').on('click', function() {
                Controller.refreshTable();
            });

            // 绑定强制关闭注册页按钮事件（仅超级管理员可见）
            $('.btn-close-register').off('click').on('click', function() {
                var selections = table.bootstrapTable('getSelections') || [];
                if (!selections.length) {
                    Toastr.warning('请先勾选一个设备');
                    return;
                }
                var row = selections[0];
                Layer.confirm('确定为选中设备强制关闭注册页？', function(index) {
                    Layer.close(index);
                    Fast.api.ajax({
                        url: Fast.api.fixurl('device/forceCloseRegister'),
                        data: { device_id: row.device_id },
                        method: 'post'
                    }, function(data, ret) {
                        Toastr.success('已发送关闭指令');
                        Controller.refreshTable();
                        return false;
                    }, function(err) {
                        Toastr.error(err && err.msg ? err.msg : '操作失败');
                        return false;
                    });
                });
            });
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
                    // 处理奖品显示（支持新的多奖品格式）
                    var prizeDisplayText = '';
                    var prizeDataValue = '';
                    
                    if (item.prizes && Array.isArray(item.prizes) && item.prizes.length > 0) {
                        var prizeNames = [];
                        item.prizes.forEach(function (prize) {
                            prizeNames.push(prize.name + '(权重:' + prize.probability + ')');
                        });
                        prizeDisplayText = prizeNames.join('，');
                        prizeDataValue = JSON.stringify(item.prizes);
                    } else if (item.prize_name) {
                        // 兼容旧格式：单奖品
                        prizeDisplayText = item.prize_name;
                        prizeDataValue = item.prize_id || '';
                    } else {
                        prizeDisplayText = '';
                        prizeDataValue = '';
                    }
                    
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
                    html += '<input id="lottery-prize-' + item.id + '" class="form-control" name="row[lottery_amounts]['+item.id+'][prize_name]" value="'+prizeDisplayText+'" readonly placeholder="请选择奖品">';
                    html += '<input type="hidden" name="row[lottery_amounts]['+item.id+'][prize_id]" value=\''+(prizeDataValue)+'\' class="prize-id-input">';
                    html += '<div class="input-group-btn">';
                    html += '<button class="btn btn-default select-prize-btn" type="button"><i class="fa fa-list"></i> 选择奖品</button>';
                    html += '</div>';
                    html += '</div>';
                    // 显示奖品权重信息（由原“概率”改为“权重”）
                    if (item.prizes && item.prizes.length > 0) {
                        var totalWeight = 0;
                        item.prizes.forEach(function(prize) {
                            totalWeight += parseFloat(prize.probability);
                        });
                        html += '<small class="text-muted">已配置 ' + item.prizes.length + ' 个奖品，总权重：' + totalWeight.toFixed(2) + '</small>';
                    } else if (item.prize_type) {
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

                // 渲染后规范金额输入为两位小数，并绑定事件
                (function bindAmountFormatHandlers(){
                    try {
                        // 初始规范：已有值统一补齐为两位小数
                        $list.find('input[name$="[amount]"]').each(function(){
                            var v = $(this).val();
                            if (v === undefined || v === null || v === '') return;
                            var n = parseFloat(v);
                            if (!isNaN(n)) {
                                $(this).val(n.toFixed(2));
                            }
                        });

                        // 输入时限制最多两位小数与合法字符
                        $list.off('input.format-amount').on('input.format-amount', 'input[name$="[amount]"]', function(){
                            var v = $(this).val() || '';
                            // 仅保留数字与小数点
                            v = v.replace(/[^\d.]/g, '');
                            // 只保留第一个小数点
                            var firstDot = v.indexOf('.');
                            if (firstDot !== -1) {
                                // 去除后续所有小数点
                                var head = v.slice(0, firstDot + 1);
                                var tail = v.slice(firstDot + 1).replace(/\./g, '');
                                v = head + tail;
                            }
                            // 限制两位小数
                            if (firstDot !== -1) {
                                var parts = v.split('.');
                                var intPart = parts[0];
                                var decPart = (parts[1] || '').slice(0, 2);
                                v = intPart + (decPart ? '.' + decPart : '.');
                            }
                            $(this).val(v);
                        });

                        // 失焦时自动补齐两位小数
                        $list.off('blur.format-amount').on('blur.format-amount', 'input[name$="[amount]"]', function(){
                            var v = $(this).val();
                            if (v === undefined || v === null || v === '') return;
                            var n = parseFloat(v);
                            if (!isNaN(n)) {
                                $(this).val(n.toFixed(2));
                            }
                        });
                    } catch(e) {
                        console.warn('绑定金额格式化事件失败:', e);
                    }
                })();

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
            // 获取设备绑定的供应商ID和实体商家ID
            // 获取绑定的供应商（多选）与实体商家ID
            var supplierIds = $('#c-jiangpin_gongyingshang_id').val() || [];
            var merchantId = $('#c-shiti_shangjia_id').val() || '';
            // 兼容单选返回字符串的情况，统一转为数组
            if (typeof supplierIds === 'string' && supplierIds) {
                supplierIds = [supplierIds];
            }
            // 作用域限定：奖品配置列表容器
            var $list = $('#lottery-amounts-list');
            
            console.log('bindSelectPage 被调用');
            console.log('绑定的供应商ID列表:', supplierIds, '实体商家ID:', merchantId);
            
            // 仅在奖品配置列表中绑定选择按钮事件，避免影响其他输入组（如分享上传）
            $list.off('click.prize-select', '.input-group-btn button').on('click.prize-select', '.input-group-btn button', function(e) {
                e.preventDefault();
                
                var $btn = $(this);
                var $item = $btn.closest('.lottery-amount-item');
                var $prizeNameInput = $item.find('input[name*="[prize_name]"]');
                var $prizeIdInput = $item.find('.prize-id-input');
                // 读取当前价池金额，用于前端等额过滤（体验区规则）
                var currentLotteryAmountVal = $item.find('input[name$="[amount]"]').val();
                var currentLotteryAmount = currentLotteryAmountVal ? parseFloat(currentLotteryAmountVal) : null;
                // 打开选择器前即刻规范为两位小数，避免未触发blur导致不一致
                if (currentLotteryAmount !== null && !isNaN(currentLotteryAmount)) {
                    var fixed = currentLotteryAmount.toFixed(2);
                    $item.find('input[name$="[amount]"]').val(fixed);
                    currentLotteryAmount = parseFloat(fixed);
                }
                
                console.log('选择奖品按钮被点击');
                // 记录最近点击的价池金额，供弹窗兜底读取
                try {
                    window.lastClickedLotteryAmount = currentLotteryAmount;
                    window.currentLotteryAmount = currentLotteryAmount;
                } catch (e) {}
                
                // 检查是否已绑定供应商或实体商家
                if ((!supplierIds || supplierIds.length === 0) && !merchantId) {
                    alert('请先绑定奖品供应商或实体商家');
                    return false;
                }
                
                // 构建过滤参数（传入供应商ID数组；商家ID通过 options 传递）
                var supplierUserIdParam = supplierIds;
                
                // 移除直接字符串URL，统一使用 Fast.api.fixurl
                // var url = "prize/index?dialog=1&supplier_user_id=" + supplierUserIdParam;
                var url = Fast.api.fixurl('prize/index');
                console.log('打开奖品选择弹窗, URL:', url);
                
                // 创建自定义奖品选择弹窗，委托到 DevicePrizeSelector（统一使用 API 获取数据）
                // 读取当前分润配置ID与设备ID，以便按价池过滤
                var currentConfigId = (window.currentConfigId || window.currentProfitConfigId || null);
                var deviceIdVal = $('#c-device_id').val() || '';

                // 若未选择任何价格专区（分润配置），直接阻止打开选择器，避免回退到通用列表
                if (!currentConfigId) {
                    try { Toastr.warning('请先在“价格专区配置”选择一个价格专区'); } catch(e) { alert('请先选择价格专区'); }
                    return false;
                }

                DevicePrizeSelector.showPrizeSelector(supplierUserIdParam, function(selectedPrizes) {
                    if (selectedPrizes && selectedPrizes.length > 0) {
                        // 支持多奖品配置，将所有选中的奖品及权重保存
                        var prizesData = [];
                        var prizeNames = [];
                        var totalWeight = 0;
                        
                        selectedPrizes.forEach(function(prize) {
                            prizesData.push({
                                id: prize.id,
                                name: prize.prize_name,
                                probability: prize.probability,
                                supplier_user_id: prize.supplier_user_id,
                                // 判断来源：若奖品的 supplier_user_id 属于绑定的供应商ID，则视为供应商奖品，否则为商家奖品
                                type: (supplierIds && supplierIds.map(function(x){return x.toString();}).indexOf(String(prize.supplier_user_id)) !== -1) ? 'supplier' : 'merchant'
                            });
                            var priceText = '';
                            if (typeof prize.activity_price !== 'undefined' && prize.activity_price !== null) {
                                priceText = '活动价:¥' + Number(prize.activity_price).toFixed(2);
                            } else if (typeof prize.original_price !== 'undefined' && prize.original_price !== null) {
                                priceText = '原价:¥' + Number(prize.original_price).toFixed(2);
                            }
                            prizeNames.push(prize.prize_name + (priceText ? '（' + priceText + '）' : '') + ' 权重:' + prize.probability);
                            totalWeight += parseFloat(prize.probability);
                        });
                        
                        // 将奖品数据保存到隐藏字段
                        $prizeIdInput.val(JSON.stringify(prizesData));
                        $prizeNameInput.val(prizeNames.join(', '));
                        
                        // 更新显示信息
                        $item.find('small.text-muted').remove();
                        var summaryText = '已选择 ' + selectedPrizes.length + ' 个奖品，总权重：' + totalWeight.toFixed(2);
                        $prizeNameInput.parent().append('<small class="text-muted">' + summaryText + '</small>');
                        
                        // 持久化：按类型将选择保存到分润配置（后端 Device::savePrizes）
                        try {
                            var cfgId = (window.currentConfigId || window.currentProfitConfigId || null);
                            if (!cfgId) {
                                try { Toastr.warning('未选中分润配置，已仅填充表单未保存'); } catch(e) { alert('未选中分润配置，已仅填充表单未保存'); }
                            } else {
                                var supplierArr = prizesData.filter(function(p){ return p.type === 'supplier'; });
                                var merchantArr = prizesData.filter(function(p){ return p.type === 'merchant'; });

                                // 定义保存函数
                                var saveByType = function(type, arr) {
                                    return new Promise(function(resolve, reject){
                                        if (!arr || arr.length === 0) { return resolve({skip:true}); }
                                        Fast.api.ajax({
                                            url: Fast.api.fixurl('device/savePrizes'),
                                            type: 'POST',
                                            data: {
                                                profit_config_id: cfgId,
                                                prize_type: type,
                                                prizes: JSON.stringify(arr)
                                            }
                                        }, function(data){
                                            try {
                                                var infoMsgParts = [];
                                                var removed = (data && data.data && data.data.removed_invalid_ids) ? data.data.removed_invalid_ids : [];
                                                if (data && data.msg) { infoMsgParts.push(String(data.msg)); }
                                                if (removed && removed.length > 0) { infoMsgParts.push('已移除无效/已删除的奖品ID：' + removed.join(',')); }
                                                if (infoMsgParts.length) {
                                                    try { Toastr.info(infoMsgParts.join('；')); } catch(e) { console.log(infoMsgParts.join('；')); }
                                                }
                                            } catch(e) {}
                                            resolve(data);
                                        }, function(err){
                                            var msg = '保存奖品失败';
                                            try {
                                                if (err && err.msg) { msg = err.msg; }
                                                var removed = (err && err.data && err.data.removed_invalid_ids) ? err.data.removed_invalid_ids : [];
                                                if (removed && removed.length > 0) { msg += '；已移除无效/已删除的奖品ID：' + removed.join(','); }
                                            } catch(e) {}
                                            try { Toastr.error(msg); } catch(e) { alert(msg); }
                                            console && console.warn && console.warn('保存奖品失败(Fast.api.ajax):', err);
                                            reject(err);
                                        });
                                    });
                                };

                                // 依次保存两类，保证顺序与提示清晰
                                saveByType('supplier', supplierArr)
                                    .then(function(res1){ return saveByType('merchant', merchantArr).then(function(res2){ return [res1, res2]; }); })
                                    .then(function(results){
                                        try { Toastr.success('奖品已保存到分润配置'); } catch(e) { console.log('奖品已保存到分润配置'); }
                                        // 刷新右侧预览缓存并界面
                                        if (typeof window.configPrizes === 'object') {
                                            window.configPrizes[cfgId] = prizesData.slice();
                                        }
                                        if (typeof updatePrizePreviewForConfig === 'function') {
                                            updatePrizePreviewForConfig();
                                        }
                                    })
                                    .catch(function(err){
                                        var msg = (err && err.msg) ? err.msg : '保存奖品失败';
                                        try {
                                            var removed = (err && err.data && err.data.removed_invalid_ids) ? err.data.removed_invalid_ids : [];
                                            if (removed && removed.length > 0) { msg += '；已移除无效/已删除的奖品ID：' + removed.join(','); }
                                        } catch(e) {}
                                        try { Toastr.error(msg); } catch(e) { alert(msg); }
                                    });
                            }
                        } catch (e) {
                            console.warn('保存奖品到分润配置时发生异常:', e);
                        }
                        
                        console.log('奖品配置完成:', prizesData);
                    }
                }, { merchantId: merchantId, profitConfigId: currentConfigId, deviceId: deviceIdVal, lotteryAmount: currentLotteryAmount });
                
                return false;
            });
        },
        
        // 显示自定义奖品选择器弹窗
        showPrizeSelector: function (supplierUserIds, callback, options) {
            // 统一委托到 device-prize-selector 模块，避免在视图或此文件中堆砌 UI 代码
            return DevicePrizeSelector.showPrizeSelector(supplierUserIds, callback, options || {});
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
            
            // 更新页面上的统计信息（与模板中的ID选择器一致）
            $('#online-count').text(onlineCount);
            $('#offline-count').text(offlineCount);
            $('#total-count').text(totalCount);
            $('#last-update').text(new Date().toLocaleTimeString());
        },

        // WebSocket连接管理
        websocket: null,
        websocketConnected: false,
        // 始终保持的30秒刷新（与断线轮询互斥），确保页面统计与状态稳定更新
        alwaysRefreshInterval: null,
        
        // 初始化WebSocket连接
        initWebSocket: function() {
            try {
                // 检查是否已经连接
                if (Controller.websocketConnected && Controller.websocket) {
                    return;
                }
                
                // 通过 RequireJS 加载 Socket.IO，避免匿名define冲突与全局变量未定义
                require(['socket.io'], function(ioClient){
                    try {
                        // 兼容：有的 UMD 版本会同时挂载到 window.io
                        if (typeof window !== 'undefined' && typeof window.io === 'undefined' && ioClient) {
                            window.io = ioClient;
                        }
                        Controller.connectWebSocket();
                    } catch (e) {
                        console.warn('Socket.IO 初始化失败，使用定时刷新:', e);
                        Controller.startPolling();
                    }
                }, function(err){
                    console.warn('无法加载Socket.IO客户端，将使用定时刷新', err);
                    Controller.startPolling();
                });
                // 无论是否使用WebSocket，都保持每30秒一次的稳定刷新
                Controller.startAlwaysRefresh();
            } catch (error) {
                console.warn('WebSocket初始化失败，使用定时刷新:', error);
                Controller.startPolling();
                Controller.startAlwaysRefresh();
            }
        },
        
        // 连接WebSocket服务器
        connectWebSocket: function() {
            try {
                // 动态选择连接地址与路径：
                // - 本地开发直接连 127.0.0.1:3001
                // - 线上环境走域名，并通过 Nginx 代理到 /im/socket.io/
                var origin = (window.location && window.location.origin) ? window.location.origin.replace(/\/+$/, '') : '';
                var isLocal = /^http:\/\/(127\.0\.0\.1|localhost)(:|$)/.test(origin);
                var endpoint = isLocal ? 'http://127.0.0.1:3001' : origin;
                var socketPath = isLocal ? '/socket.io/' : '/im/socket.io/';

                Controller.websocket = (typeof io !== 'undefined' ? io : (window && window.io)) (endpoint, {
                    transports: ['websocket', 'polling'],
                    timeout: 5000,
                    reconnection: true,
                    reconnectionDelay: 2000,
                    reconnectionAttempts: 5,
                    path: socketPath
                });
                
                Controller.websocket.on('connect', function() {
                    console.log('WebSocket连接成功');
                    Controller.websocketConnected = true;
                    // 停止备用的轮询刷新（如之前因断线开启）
                    Controller.stopPolling();
                    
                    // 注册为后台管理端
                    Controller.websocket.emit('admin_register', {
                        type: 'admin',
                        timestamp: new Date().getTime()
                    });
                });
                
                Controller.websocket.on('disconnect', function() {
                    console.log('WebSocket连接断开');
                    Controller.websocketConnected = false;
                    // 启用30s轮询作为断线容错
                    Controller.startPolling();
                    // 保持稳定刷新
                    Controller.startAlwaysRefresh();
                });
                
                Controller.websocket.on('connect_error', function(error) {
                    console.warn('WebSocket连接失败:', error);
                    Controller.websocketConnected = false;
                    // 如果WebSocket连接失败，启用定时刷新
                    Controller.startPolling();
                    // 保持稳定刷新
                    Controller.startAlwaysRefresh();
                });
                
                // 后台管理端注册响应
                Controller.websocket.on('admin_register_response', function(data) {
                    console.log('后台管理端注册响应:', data);
                    if (data.success) {
                        console.log('后台管理端注册成功');
                    }
                });

                // 设备列表更新
                Controller.websocket.on('device_list_update', function(deviceList) {
                    console.log('设备列表更新:', deviceList);
                    // 将 device_list_update 合并到现有表格数据，不走HTTP刷新
                    var table = $("#table");
                    var rows = table.bootstrapTable('getData') || [];
                    var idMap = {};
                    for (var i = 0; i < rows.length; i++) {
                        var rid = rows[i].device_id;
                        if (rid) idMap[rid] = i;
                    }
                    if (Array.isArray(deviceList)) {
                        for (var j = 0; j < deviceList.length; j++) {
                            var dev = deviceList[j];
                            var idx = idMap[dev.device_id];
                            if (typeof idx === 'number') {
                                rows[idx].is_online = dev.is_online;
                                rows[idx].last_heartbeat = dev.last_heartbeat;
                                // 兼容字段
                                if (dev.heartbeat_status) {
                                    rows[idx].heartbeat_status = dev.heartbeat_status;
                                }
                            }
                        }
                        // 重新加载表格并更新统计
                        table.bootstrapTable('load', rows);
                        if (typeof Controller.updateStats === 'function') {
                            Controller.updateStats(rows);
                        }
                    } else {
                        // 无法解析时，回退为刷新
                        Controller.refreshTable();
                    }
                });

                // 监听设备状态变化
                Controller.websocket.on('device_status_change', function(data) {
                    console.log('收到设备状态变化:', data);
                    Controller.handleDeviceStatusChange(data);
                });
                
                // 监听设备注册事件
                Controller.websocket.on('device_registered', function(data) {
                    console.log('设备注册:', data);
                    Controller.refreshTable();
                });
                
                // 监听设备断开事件
                Controller.websocket.on('device_disconnected', function(data) {
                    console.log('设备断开:', data);
                    Controller.refreshTable();
                });
                
            } catch (error) {
                console.warn('WebSocket连接异常:', error);
                Controller.startPolling();
            }
        },
        
        // 处理设备状态变化
        handleDeviceStatusChange: function(data) {
            var table = $("#table");
            var tableData = table.bootstrapTable('getData');
            var updated = false;
            
            // 更新表格中对应设备的状态
            for (var i = 0; i < tableData.length; i++) {
                if (tableData[i].device_id === data.device_id) {
                    tableData[i].is_online = data.is_online;
                    tableData[i].last_heartbeat = data.last_heartbeat;
                    tableData[i].heartbeat_status = data.heartbeat_status || 'healthy';
                    updated = true;
                    break;
                }
            }
            
            if (updated) {
                // 刷新表格显示
                table.bootstrapTable('load', tableData);
                // 更新统计信息
                Controller.updateStats(tableData);
            }
        },
        
        // 刷新表格数据
        refreshTable: function() {
            var table = $("#table");
            table.bootstrapTable('refresh');
        },
        
        // 启动定时刷新（WebSocket连接失败时的备用方案）
        startPolling: function() {
            if (Controller.pollingInterval) {
                clearInterval(Controller.pollingInterval);
            }
            
            Controller.pollingInterval = setInterval(function() {
                Controller.refreshTable();
            }, 30000); // 每30秒刷新一次
        },
        
        // 停止定时刷新
        stopPolling: function() {
            if (Controller.pollingInterval) {
                clearInterval(Controller.pollingInterval);
                Controller.pollingInterval = null;
            }
        },
        
        // 稳定的每30秒刷新（在断线轮询开启时避免重复刷新）
        startAlwaysRefresh: function() {
            if (Controller.alwaysRefreshInterval) {
                clearInterval(Controller.alwaysRefreshInterval);
            }
            Controller.alwaysRefreshInterval = setInterval(function() {
                // 若断线轮询已启用，则避免重复刷新
                if (Controller.pollingInterval) return;
                Controller.refreshTable();
            }, 30000);
        },
        stopAlwaysRefresh: function() {
            if (Controller.alwaysRefreshInterval) {
                clearInterval(Controller.alwaysRefreshInterval);
                Controller.alwaysRefreshInterval = null;
            }
        },
api: {
    bindevent: function () {
        Form.api.bindevent($("form[role=form]"));
    }
}
};
return Controller;
});