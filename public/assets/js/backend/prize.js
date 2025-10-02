define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 添加调试日志
            console.log("=== Prize Page JavaScript Debug ===");
            console.log("Initializing prize table...");
            
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: Fast.api.fixurl('prize/index') + location.search,
                    add_url: 'prize/add?dialog=1',
                    edit_url: 'prize/edit?dialog=1',
                    del_url: 'prize/del',
                    multi_url: 'prize/multi',
                    import_url: 'prize/import',
                    dragsort_url: '', // 禁用拖拽排序功能
                    table: 'prize',
                }
            });
            
            // 初始化表格
            var table = $("#table");
            
            // 添加AJAX请求前的调试
            table.on('pre-body.bs.table', function (e, data) {
                console.log("Table pre-body event triggered");
                console.log("Data received:", data);
            });
            
            // 添加AJAX请求完成后的调试
            table.on('post-body.bs.table', function (e, data) {
                console.log("Table post-body event triggered");
                console.log("Rendered data:", data);
                console.log("Table rows count:", table.find('tbody tr').length);
            });
            
            // 添加加载事件调试
            table.on('load-success.bs.table', function (e, data) {
                console.log("=== Table Load Success ===");
                console.log("Response data:", data);
                console.log("Total records:", data.total);
                console.log("Rows count:", data.rows ? data.rows.length : 0);
                // 清除一次性重试标记
                table.data('retry-once', false);

                if (data.rows && data.rows.length > 0) {
                    console.log("First row data:", data.rows[0]);
                    data.rows.forEach(function(row, index) {
                        console.log("Row " + index + ":", {
                            id: row.id,
                            prize_name: row.prize_name,
                            supplier_user_text: row.supplier_user_text,
                            status: row.status
                        });
                    });
                } else {
                    console.warn("No rows data received!");
                }
            });
            
            table.on('load-error.bs.table', function (e, status, res) {
                // 0 通常表示请求被取消或网络瞬断，并不是真错误
                if (status === 0) {
                    console.warn("Request aborted or network hiccup, will retry once.");
                    // 仅重试一次，避免无限循环
                    if (!table.data('retry-once')) {
                        table.data('retry-once', true);
                        setTimeout(function(){
                            try {
                                $(table).bootstrapTable('refresh', {silent: true});
                            } catch (err) {
                                console.warn('Silent refresh failed:', err);
                            }
                        }, 400);
                    }
                    return;
                }
                console.error("=== Table Load Error ===");
                console.error("Status:", status);
                console.error("Response:", res);
            });
            
            // 初始化表格配置
            var currentStatusFilter = (function(){
                var $activeA = $("ul.nav-tabs[data-field='status'] li.active a");
                var val = ($activeA.length ? $activeA.data('value') : '') || '';
                console.log('[Prize] init status filter =', val);
                return val === undefined || val === null ? '' : String(val);
            })();
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                sortOrder: 'desc',
                sidePagination: 'server',
                search: false,
                showRefresh: true,
                showToggle: true,
                showColumns: true,
                // 保证操作列读取到 extend，避免 dragsort_url 未定义
                extend: { dragsort_url: '' },
                queryParams: function(params) {
                    var $activeA = $("ul.nav-tabs[data-field='status'] li.active a");
                    var tabVal = ($activeA.length ? $activeA.data('value') : '') || '';
                    currentStatusFilter = (tabVal === undefined || tabVal === null) ? '' : String(tabVal);
                    if (currentStatusFilter !== '') {
                        params.status = currentStatusFilter;
                    } else {
                        delete params.status;
                    }
                    console.log('[Prize] queryParams =', params);
                    return params;
                },
                // 添加响应处理器，确保数据格式正确
                responseHandler: function(res) {
                    console.log("=== Response Handler ===");
                    console.log("Original response:", res);
                    
                    // 如果返回的是标准格式 {code: 1, msg: '', data: {total: x, rows: []}}
                    if (res && res.code === 1 && res.data) {
                        var result = {
                            total: res.data.total || 0,
                            rows: res.data.rows || []
                        };
                        console.log("Processed response:", result);
                        return result;
                    }
                    
                    // 如果已经是Bootstrap Table期望的格式
                    if (res && (res.total !== undefined || res.rows !== undefined)) {
                        console.log("Direct response format:", res);
                        return res;
                    }
                    
                    // 默认返回空数据
                    console.warn("Unexpected response format, returning empty data");
                    return {total: 0, rows: []};
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id'), width: 80, sortable: true},
                        {field: 'supplier_user_text', title: '供应商', width: 150, operate: 'LIKE'},
                        {field: 'prize_name', title: '奖品名称', width: 200, operate: 'LIKE'},
                        {field: 'original_price', title: '原价', width: 100, sortable: true, formatter: function(value) {
                            return value ? '¥' + parseFloat(value).toFixed(2) : '-';
                        }},
                        {field: 'activity_price', title: '活动价', width: 100, sortable: true, formatter: function(value) {
                            return value ? '¥' + parseFloat(value).toFixed(2) : '-';
                        }},
                        {field: 'price_pool', title: '奖池', width: 120, operate: 'LIKE'},
                        {field: 'stock_quantity', title: '库存', width: 80, sortable: true},
                        {field: 'status', title: __('Status'), width: 80, searchList: {"0":__('Hidden'),"1":__('Normal')}, formatter: Table.api.formatter.status},
                        {field: 'createtime', title: __('Createtime'), width: 150, operate: 'RANGE', addclass: 'datetimerange', autocomplete: false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), width: 130, align: 'center', table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });
            
            // 为表格绑定事件
            Table.api.bindevent(table);
            
            // 初始化商家奖池模块视图（去重，避免重复渲染导致并发请求）
            if (!Controller._merchantModuleInitialized) {
                Controller._merchantModuleInitialized = true;
                Controller.initMerchantPoolModule();
            }

            // 初始化供应商奖池模块视图（去重）
            if (!Controller._supplierModuleInitialized) {
                Controller._supplierModuleInitialized = true;
                Controller.initSupplierPoolModule();
            }
            
            // 标签页切换事件（联动状态筛选）
            $('a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
                var target = $(e.target).attr("href");
                var $a = $(e.target);
                var $ul = $a.closest('ul.nav-tabs');
                if ($ul && $ul.data('field') === 'status') {
                    var val = $a.data('value');
                    currentStatusFilter = (val === undefined || val === null) ? '' : String(val);
                    console.log('[Prize] tab switched, currentStatusFilter =', currentStatusFilter);
                    try {
                        $(table).bootstrapTable('refresh', {silent: true});
                    } catch (err) {
                        console.warn('Refresh with status filter failed:', err);
                    }
                }
                if (target === '#merchant-pool') {
                    if (!Controller._merchantModuleInitialized) {
                        Controller._merchantModuleInitialized = true;
                        Controller.initMerchantPoolModule();
                    }
                } else if (target === '#supplier-pool') {
                    if (!Controller._supplierModuleInitialized) {
                        Controller._supplierModuleInitialized = true;
                        Controller.initSupplierPoolModule();
                    }
                } else if (target === '#one') {
                    // 切回到“全部/启用/禁用”等状态筛选所在面板时，主动刷新主表
                    try {
                        $(table).bootstrapTable('refresh');
                    } catch (err) {
                        console.warn('Refresh main prize table failed:', err);
                    }
                }
            });
        },
        
        // 初始化商家奖池表格
        initMerchantPoolTable: function() {
            var merchantTable = $("#merchant-table");
            
            merchantTable.bootstrapTable({
                // 使用标准后台入口路径，兼容内置服务器与正式环境
                url: Fast.api.fixurl('merchantpool/getMerchants'),
                method: 'post',
                sidePagination: 'server',
                pagination: true,
                pageSize: 20,
                pageList: [10, 20, 50, 100],
                sortName: 'id',
                sortOrder: 'desc',
                showRefresh: true,
                showToggle: true,
                showColumns: true,
                extend: { dragsort_url: '' },
                responseHandler: function(res) {
                    if (res && (res.data || res.rows)) {
                        return {
                            total: res.count || res.total || (res.data && res.data.length) || 0,
                            rows: res.data || res.rows || []
                        };
                    }
                    return res;
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID', width: 80, sortable: true},
                        {field: 'username', title: '商家用户名', width: 150, operate: 'LIKE'},
                        {field: 'nickname', title: '商家昵称', width: 150, operate: 'LIKE'},
                        {field: 'mobile', title: '手机号', width: 120, operate: 'LIKE'},
                        {field: 'email', title: '邮箱', width: 150, operate: 'LIKE'},
                        {field: 'pool_count', title: '奖池数量', width: 100, align: 'center', sortable: false, operate: false},
                        {field: 'total_products', title: '商品总数', width: 100, align: 'center', sortable: false, operate: false},
                        {field: 'createtime', title: '创建时间', width: 150, operate: 'RANGE', addclass: 'datetimerange', autocomplete: false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: '操作', width: 120, align: 'center', formatter: function(value, row, index) {
                            return '<a href="' + Fast.api.fixurl('merchantpool/detail') + '?merchant_id=' + row.id + '" class="btn btn-xs btn-primary">查看奖池</a>';
                        }}
                    ]
                ]
            });
        },
        
        // 初始化供应商奖池表格
        initSupplierPoolTable: function() {
            var supplierTable = $("#supplier-table");
            
            supplierTable.bootstrapTable({
                // 使用标准后台入口路径，兼容内置服务器与正式环境
                url: Fast.api.fixurl('supplierpool/getSuppliers'),
                method: 'post',
                sidePagination: 'server',
                pagination: true,
                pageSize: 20,
                pageList: [10, 20, 50, 100],
                sortName: 'id',
                sortOrder: 'desc',
                showRefresh: true,
                showToggle: true,
                showColumns: true,
                extend: { dragsort_url: '' },
                responseHandler: function(res) {
                    if (res && (res.data || res.rows)) {
                        return {
                            total: res.count || res.total || (res.data && res.data.length) || 0,
                            rows: res.data || res.rows || []
                        };
                    }
                    return res;
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID', width: 80, sortable: true},
                        {field: 'username', title: '供应商用户名', width: 150, operate: 'LIKE'},
                        {field: 'nickname', title: '供应商昵称', width: 150, operate: 'LIKE'},
                        {field: 'mobile', title: '手机号', width: 120, operate: 'LIKE'},
                        {field: 'email', title: '邮箱', width: 150, operate: 'LIKE'},
                        {field: 'pool_count', title: '奖池数量', width: 100, align: 'center', sortable: false, operate: false},
                        {field: 'total_products', title: '商品总数', width: 100, align: 'center', sortable: false, operate: false},
                        {field: 'createtime', title: '创建时间', width: 150, operate: 'RANGE', addclass: 'datetimerange', autocomplete: false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: '操作', width: 120, align: 'center', formatter: function(value, row, index) {
                            return '<a href="' + Fast.api.fixurl('supplierpool/detail') + '?supplier_id=' + row.id + '" class="btn btn-xs btn-primary">查看奖池</a>';
                        }}
                    ]
                ]
            });
        },

        // 初始化商家奖池模块视图（仅显示“20卡片”和“更多”）
        initMerchantPoolModule: function() {
            var container = $('#merchant-table');
            container.empty();
            container.html('<div class="alert alert-info">正在加载商家价格奖池...</div>');
            console.debug('Merchant pools: requesting pricepool/list');
            var reqMerchantPools = $.get(Fast.api.fixurl('pricepool/list'));
            reqMerchantPools.done(function(res) {
                var pools = (res && res.code === 1) ? res.data : [];
                if (!pools || pools.length === 0) {
                    container.html('<div class="alert alert-warning">暂无价格奖池配置</div>');
                    return;
                }
                // 保留原始全部价格池用于“更多”下拉显示
                var allPools = pools.slice();
                // 过滤无产品的价格卡片（用于默认卡片与列表展示）
                pools = pools.filter(function(item){
                    var cnt = item.merchant_count != null ? item.merchant_count : (item.total_count || 0);
                    return parseInt(cnt, 10) > 0;
                });
                if (!pools.length) {
                    container.html('<div class="alert alert-info">暂无含商品的价格卡片</div>');
                    return;
                }
                // 选择默认20元卡片（若不存在则选第一个）
                var defaultPool = null;
                for (var i = 0; i < pools.length; i++) {
                    var amt = parseFloat(pools[i].lottery_amount || 0);
                    var cnt = pools[i].merchant_count != null ? pools[i].merchant_count : (pools[i].total_count || 0);
                    if (amt === 20 && parseInt(cnt, 10) > 0) { defaultPool = pools[i]; break; }
                }
                if (!defaultPool) defaultPool = pools[0];
                var otherPools = pools.filter(function(p){ return p.id !== defaultPool.id; });

                // 渲染默认（20）卡片
                var defCard = $('<div class="col-sm-4" style="padding:10px;"></div>');
                var defCountText = '产品数量：' + (defaultPool.merchant_count != null ? defaultPool.merchant_count : (defaultPool.total_count || 0));
                var defHtml = ''+
                    '<div class="panel panel-primary">'+
                    '  <div class="panel-heading" style="text-align:center;"><strong style="font-size:20px;line-height:1;">¥'+ (parseFloat(defaultPool.lottery_amount || 0).toFixed(2)) +'</strong><br><span class="label label-info">'+ (defaultPool.config_name || '未命名') +'</span></div>'+
                    '  <div class="panel-body" style="min-height:160px;text-align:center;padding:20px;">'+
                    '    <p class="text-muted" style="margin-bottom:15px;">'+ defCountText +'</p>'+
                    '    <button class="btn btn-sm btn-primary view-prizes" data-config-id="'+ defaultPool.id +'">查看奖品</button>'+
                    '  </div>'+
                    '</div>';
                defCard.html(defHtml);
                container.append(defCard);

                // 渲染"更多"选择卡片
                var moreCard = $('<div class="col-sm-4" style="padding:10px;"></div>');
                // “更多”中显示全部价格池（含默认与无商品的池）并移除 input-sm 以避免文字被截断
                var selectHtml = '<select class="form-control merchant-pool-select" style="margin-bottom:10px;">';
                allPools.forEach(function(item){
                    var cntAll = item.merchant_count != null ? item.merchant_count : (item.total_count || 0);
                    selectHtml += '<option value="'+ item.id +'">¥'+ (parseFloat(item.lottery_amount || 0).toFixed(2)) +' - '+ (item.config_name || '') +'（产品：'+ cntAll +'）</option>';
                });
                selectHtml += '</select>';
                var moreHtml = ''+
                    '<div class="panel panel-default">'+
                    '  <div class="panel-heading" style="text-align:center;">更多</div>'+
                    '  <div class="panel-body" style="min-height:160px;text-align:center;padding:20px;display:flex;flex-direction:column;justify-content:center;align-items:center;">'+
                    (otherPools.length ? selectHtml : '<div class="text-muted" style="margin-bottom:15px;">暂无其他价格卡片</div>')+
                    '    <button class="btn btn-sm btn-default select-pool-view-merchant" '+ (otherPools.length ? '' : 'disabled') +'>选择并查看</button>'+
                    '  </div>'+
                    '</div>';
                moreCard.html(moreHtml);
                container.append(moreCard);

                // 绑定事件：默认查看与更多选择查看
                container.off('click.viewPrizes').on('click.viewPrizes', '.view-prizes', function() {
                    var configId = $(this).data('config-id');
                    $.get(Fast.api.fixurl('pricepool/prizes'), { config_id: configId }, function(resp) {
                        var data = (resp && resp.code === 1) ? resp.data : null;
                        if (!data || !data.merchant) {
                            $('#merchant-pool-detail').html('<div class="alert alert-danger">未获取到奖品数据</div>');
                            return;
                        }
                        Controller.renderPrizeCards('#merchant-pool-detail', data.merchant.data, {
                            title: '商家奖品（价格池：¥' + (data.config && data.config.lottery_amount != null ? parseFloat(data.config.lottery_amount).toFixed(2) : '-') + '）'
                        });
                    });
                });
                container.off('click.selectPoolMerchant').on('click.selectPoolMerchant', '.select-pool-view-merchant', function() {
                    var selectedId = container.find('.merchant-pool-select').val();
                    if (!selectedId) return;
                    $.get(Fast.api.fixurl('pricepool/prizes'), { config_id: selectedId }, function(resp) {
                        var data = (resp && resp.code === 1) ? resp.data : null;
                        if (!data || !data.merchant) {
                            $('#merchant-pool-detail').html('<div class="alert alert-danger">未获取到奖品数据</div>');
                            return;
                        }
                        Controller.renderPrizeCards('#merchant-pool-detail', data.merchant.data, {
                            title: '商家奖品（价格池：¥' + (data.config && data.config.lottery_amount != null ? parseFloat(data.config.lottery_amount).toFixed(2) : '-') + '）'
                        });
                    });
                });
            }).fail(function(xhr, status, err){
                console.error('Merchant pricepool/list request failed:', status, xhr && xhr.status, err || (xhr && xhr.statusText));
                container.html('<div class="alert alert-danger">请求失败：' + (xhr && xhr.status) + ' ' + (err || (xhr && xhr.statusText) || status) + '</div>');
            }).always(function(){
                console.debug('Merchant pools: request finished');
            });
        },

        // 初始化供应商奖池模块视图
        initSupplierPoolModule: function() {
            var container = $('#supplier-table');
            container.empty();
            container.html('<div class="alert alert-info">正在加载供应商列表...</div>');
            console.debug('Supplier pools: requesting supplierpool/getSuppliers');
            var reqSuppliers = $.post(Fast.api.fixurl('supplierpool/getSuppliers'), { limit: 100, offset: 0 });
            reqSuppliers.done(function(res) {
                var list = (res && (res.rows || res.data)) ? (res.rows || res.data) : [];
                if (!list || list.length === 0) {
                    container.html('<div class="alert alert-warning">暂无供应商主体</div>');
                    return;
                }
                list.forEach(function(row) {
                    var name = row.nickname || row.username || ('供应商#' + row.id);
                    var card = $('<div class="col-sm-4" style="padding:10px;"></div>');
                    var html = ''+
                        '<div class="panel panel-success" style="cursor:pointer;">'+
                        '  <div class="panel-heading" style="text-align:center;">'+ name +'</div>'+
                        '  <div class="panel-body" style="min-height:120px;text-align:center;padding:15px;">'+
                        '    <p class="text-muted" style="margin-bottom:15px;">点击查看该供应商的价格奖池</p>'+
                        '    <button class="btn btn-sm btn-success view-supplier-pools" data-supplier-id="'+ row.id +'">查看奖池</button>'+
                        '  </div>'+
                        '</div>';
                    card.html(html);
                    container.append(card);
                });

                // 绑定查看供应商奖池事件
                container.off('click.viewSupplierPools').on('click.viewSupplierPools', '.view-supplier-pools', function() {
                    var supplierId = $(this).data('supplier-id');
                    $.get(Fast.api.fixurl('pricepool/list'), function(resp) {
                        var pools = (resp && resp.code === 1) ? resp.data : [];
                        var detail = $('#supplier-pool-detail');
                        detail.empty();
                        if (!pools || pools.length === 0) {
                            detail.html('<div class="alert alert-warning">暂无价格奖池配置</div>');
                            return;
                        }
                        // 过滤无产品的价格卡片
                        pools = pools.filter(function(item){
                            var cnt = item.supplier_count != null ? item.supplier_count : (item.total_count || 0);
                            return parseInt(cnt, 10) > 0;
                        });
                        if (!pools.length) {
                            detail.html('<div class="alert alert-info">暂无含商品的价格卡片</div>');
                            return;
                        }
                        // 默认选择20元卡片（若不存在则选第一个）
                        var defaultPool = null;
                        for (var i = 0; i < pools.length; i++) {
                            var amt = parseFloat(pools[i].lottery_amount || 0);
                            var cnt = pools[i].supplier_count != null ? pools[i].supplier_count : (pools[i].total_count || 0);
                            if (amt === 20 && parseInt(cnt, 10) > 0) { defaultPool = pools[i]; break; }
                        }
                        if (!defaultPool) defaultPool = pools[0];
                        var otherPools = pools.filter(function(p){ return p.id !== defaultPool.id; });

                        var rowWrap = $('<div class="row"></div>');
                        // 默认（20）卡片
                        var colDef = $('<div class="col-sm-4" style="padding:10px;"></div>');
                        var defCountText = '产品数量：' + (defaultPool.supplier_count != null ? defaultPool.supplier_count : (defaultPool.total_count || 0));
                        var defHtml = ''+
                            '<div class="panel panel-info">'+
                            '  <div class="panel-heading" style="text-align:center;"><strong style="font-size:20px;line-height:1;">¥'+ (parseFloat(defaultPool.lottery_amount || 0).toFixed(2)) +'</strong><br><span>'+ (defaultPool.config_name || '') +'</span></div>'+
                            '  <div class="panel-body" style="min-height:160px;text-align:center;padding:20px;">'+
                            '    <p class="text-muted" style="margin-bottom:15px;">'+ defCountText +'</p>'+
                            '    <button class="btn btn-sm btn-info view-supplier-prizes" data-config-id="'+ defaultPool.id +'" data-supplier-id="'+ supplierId +'">查看奖品</button>'+
                            '  </div>'+
                            '</div>';
                        colDef.html(defHtml);
                        rowWrap.append(colDef);

                        // 更多选择卡片
                        var colMore = $('<div class="col-sm-4" style="padding:10px;"></div>');
                        // 供应商“更多”中显示全部价格池（含默认与无商品的池）并移除 input-sm 以避免文字被截断
                        var selectHtml = '<select class="form-control supplier-pool-select" style="margin-bottom:10px;">';
                        pools.forEach(function(item){
                            var cntAll = item.supplier_count != null ? item.supplier_count : (item.total_count || 0);
                            selectHtml += '<option value="'+ item.id +'">¥'+ (parseFloat(item.lottery_amount || 0).toFixed(2)) +' - '+ (item.config_name || '') +'（产品：'+ cntAll +'）</option>';
                        });
                        selectHtml += '</select>';
                        var moreHtml = ''+
                            '<div class="panel panel-default">'+
                            '  <div class="panel-heading">更多</div>'+
                            '  <div class="panel-body" style="min-height:160px;text-align:center;padding:20px;display:flex;flex-direction:column;justify-content:center;align-items:center;">'+
                            (otherPools.length ? selectHtml : '<div class="text-muted" style="margin-bottom:10px;">暂无其他价格卡片</div>')+
                            '    <button class="btn btn-sm btn-default select-pool-view-supplier" '+ (otherPools.length ? '' : 'disabled') +'>选择并查看</button>'+
                            '  </div>'+
                            '</div>';
                        colMore.html(moreHtml);
                        rowWrap.append(colMore);

                        detail.append('<h4>供应商价格奖池</h4>');
                        detail.append(rowWrap);
                    });
                });

                // 绑定查看供应商奖品事件
                $('#supplier-pool-detail').off('click.viewSupplierPrizes').on('click.viewSupplierPrizes', '.view-supplier-prizes', function() {
                    var configId = $(this).data('config-id');
                    $.get(Fast.api.fixurl('pricepool/prizes'), { config_id: configId }, function(resp) {
                        var data = (resp && resp.code === 1) ? resp.data : null;
                        if (!data || !data.supplier) {
                            $('#supplier-pool-detail').append('<div class="alert alert-danger" style="margin-top:10px;">未获取到奖品数据</div>');
                            return;
                        }
                        Controller.renderPrizeCards('#supplier-pool-detail', data.supplier.data, {
                            title: '供应商奖品（价格池：¥' + (data.config && data.config.lottery_amount != null ? parseFloat(data.config.lottery_amount).toFixed(2) : '-') + '）'
                        });
                    });
                });
                // 绑定更多选择查看事件
                $('#supplier-pool-detail').off('click.selectPoolSupplier').on('click.selectPoolSupplier', '.select-pool-view-supplier', function() {
                    var selectedId = $('#supplier-pool-detail').find('.supplier-pool-select').val();
                    if (!selectedId) return;
                    $.get(Fast.api.fixurl('pricepool/prizes'), { config_id: selectedId }, function(resp) {
                        var data = (resp && resp.code === 1) ? resp.data : null;
                        if (!data || !data.supplier) {
                            $('#supplier-pool-detail').append('<div class="alert alert-danger" style="margin-top:10px;">未获取到奖品数据</div>');
                            return;
                        }
                        Controller.renderPrizeCards('#supplier-pool-detail', data.supplier.data, {
                            title: '供应商奖品（价格池：¥' + (data.config && data.config.lottery_amount != null ? parseFloat(data.config.lottery_amount).toFixed(2) : '-') + '）'
                        });
                    });
                });
            }).fail(function(xhr, status, err){
                console.error('Supplier getSuppliers request failed:', status, xhr && xhr.status, err || (xhr && xhr.statusText));
                container.html('<div class="alert alert-danger">请求失败：' + (xhr && xhr.status) + ' ' + (err || (xhr && xhr.statusText) || status) + '</div>');
            }).always(function(){
                console.debug('Supplier pools: suppliers request finished');
            });
        },

        // 通用：将奖品列表渲染为卡片
        renderPrizeCards: function(containerSelector, prizes, options) {
            var container = $(containerSelector);
            options = options || {};
            container.empty();
            container.append('<h4>' + (options.title || '奖品列表') + '</h4>');
            if (!prizes || prizes.length === 0) {
                container.append('<div class="alert alert-info">没有奖品</div>');
                return;
            }
            var row = $('<div class="row"></div>');
            prizes.forEach(function(p) {
                var col = $('<div class="col-sm-3" style="padding:10px;"></div>');
                var price = (p.original_price != null) ? ('¥' + parseFloat(p.original_price).toFixed(2)) : ((p.price != null) ? ('¥' + parseFloat(p.price).toFixed(2)) : ((p.activity_price != null) ? ('¥' + parseFloat(p.activity_price).toFixed(2)) : '-'));
                var imageHtml = p.image ? ('<img src="' + p.image + '" style="width:100%;height:120px;object-fit:cover;border-radius:4px;"/>') : '<div class="text-muted" style="height:120px;display:flex;align-items:center;justify-content:center;background:#f7f7f7;border-radius:4px;">无图片</div>';
                var html = ''+
                    '<div class="panel panel-default prize-card" style="cursor:pointer;">'+
                    '  <div class="panel-body">'+ imageHtml +
                    '    <h5 style="margin-top:10px;">' + (p.prize_name || p.name || '未命名奖品') + '</h5>'+
                    '    <div class="text-muted">原价：' + price + '</div>'+
                    '  </div>'+
                    '</div>';
                var $card = $(html);
                $card.data('detail', {
                    id: p.id,
                    name: p.prize_name || p.name,
                    image: p.image || p.prize_image,
                    original_price: p.original_price || null,
                    price: p.price || p.activity_price || null,
                    supplier: p.supplier || p.supplier_user_text || null
                });
                col.append($card);
                row.append(col);
            });
            container.append(row);
            container.off('click.showPrizeDetail').on('click.showPrizeDetail', '.prize-card', function() {
                var info = $(this).data('detail') || {};
                Controller.showPrizeEditModal(info.id);
            });
        },

        // 显示产品编辑弹窗
        showPrizeEditModal: function(prizeId) {
            var modalId = 'prizeEditModal';
            var $modal = $('#' + modalId);
            
            if ($modal.length === 0) {
                var modalHtml = ''+
                    '<div id="' + modalId + '" class="modal fade" tabindex="-1" role="dialog">'+
                    '  <div class="modal-dialog modal-lg" role="document">'+
                    '    <div class="modal-content">'+
                    '      <div class="modal-header">'+
                    '        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>'+
                    '        <h4 class="modal-title">编辑产品</h4>'+
                    '      </div>'+
                    '      <div class="modal-body">'+
                    '        <div id="edit-form-container">'+
                    '          <div class="text-center">'+
                    '            <i class="fa fa-spinner fa-spin fa-2x"></i>'+
                    '            <p>正在加载编辑表单...</p>'+
                    '          </div>'+
                    '        </div>'+
                    '      </div>'+
                    '      <div class="modal-footer">'+
                    '        <button type="button" class="btn btn-primary" id="save-prize-btn">保存</button>'+
                    '        <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>'+
                    '      </div>'+
                    '    </div>'+
                    '  </div>'+
                    '</div>';
                $('body').append(modalHtml);
                $modal = $('#' + modalId);
                
                // 绑定保存按钮事件
                $modal.find('#save-prize-btn').on('click', function() {
                    var $form = $modal.find('form');
                    if ($form.length > 0) {
                        $form.submit();
                    }
                });
            }
            
            // 加载编辑表单
            var editUrl = Fast.api.fixurl('prize/edit') + '?ids=' + prizeId;
            
            $.get(editUrl, function(data) {
                // 提取表单内容
                var $tempDiv = $('<div>').html(data);
                var $form = $tempDiv.find('form');
                
                if ($form.length > 0) {
                    // 强制使用POST提交，并设置正确的提交地址到编辑接口
                    $form.attr('method', 'post');
                    $form.attr('action', editUrl);

                    $modal.find('#edit-form-container').html($form);

                    // 绑定提交：调用自定义成功处理，但让框架只弹一次提示
                    Form.api.bindevent($form, function(data, ret){
                        Controller.onEditSuccess(data, ret);
                        // 返回true，交由Fast的默认提示机制展示一次成功信息
                        return true;
                    });

                    $modal.modal('show');
                } else {
                    Toastr.error('无法加载编辑表单');
                }
            }).fail(function() {
                Toastr.error('加载编辑表单失败');
            });
        },
        
        // 编辑成功回调
        onEditSuccess: function(data, ret) {
            if (ret.code === 1) {
                // 不自动关闭弹窗，让用户手动关闭
                // $('#prizeEditModal').modal('hide');
                // 刷新页面数据
                if (typeof Controller.initMerchantPoolModule === 'function') {
                    Controller.initMerchantPoolModule();
                }
                if (typeof Controller.initSupplierPoolModule === 'function') {
                    Controller.initSupplierPoolModule();
                }
            } else {
                Toastr.error(ret.msg || '保存失败');
            }
        },

        // 显示商品详情（弹窗）
        showPrizeDetail: function(info) {
            var modalId = 'prizeDetailModal';
            var $modal = $('#' + modalId);
            if ($modal.length === 0) {
                var modalHtml = ''+
                    '<div id="' + modalId + '" class="modal fade" tabindex="-1" role="dialog">'+
                    '  <div class="modal-dialog" role="document">'+
                    '    <div class="modal-content">'+
                    '      <div class="modal-header">'+
                    '        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>'+
                    '        <h4 class="modal-title">商品详情</h4>'+
                    '      </div>'+
                    '      <div class="modal-body">'+
                    '        <div class="media">'+
                    '          <div class="media-left">'+
                    '            <img id="pd-image" class="media-object" style="width:120px;height:120px;object-fit:cover;border-radius:4px;" />'+
                    '          </div>'+
                    '          <div class="media-body">'+
                    '            <p><strong id="pd-name"></strong></p>'+
                    '            <p>原价：<span id="pd-original"></span></p>'+
                    '            <p>其他价格/概率：<span id="pd-price"></span></p>'+
                    '            <p>供应商：<span id="pd-supplier"></span></p>'+
                    '          </div>'+
                    '        </div>'+
                    '      </div>'+
                    '      <div class="modal-footer">'+
                    '        <button type="button" class="btn btn-default" data-dismiss="modal">关闭</button>'+
                    '      </div>'+
                    '    </div>'+
                    '  </div>'+
                    '</div>';
                $('body').append(modalHtml);
                $modal = $('#' + modalId);
            }
            $modal.find('#pd-image').attr('src', info.image || '');
            $modal.find('#pd-name').text(info.name || ('商品#' + (info.id || '-')));
            $modal.find('#pd-original').text(info.original_price != null ? ('¥' + parseFloat(info.original_price).toFixed(2)) : '-');
            $modal.find('#pd-price').text(info.price != null ? ('¥' + parseFloat(info.price).toFixed(2)) : '-');
            $modal.find('#pd-supplier').text(info.supplier || '-');
            $modal.modal('show');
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
    
    // 全局函数，供HTML调用
    window.refreshMerchantPool = function() {
        Controller.initMerchantPoolModule();
    };
    
    window.refreshSupplierPool = function() {
        Controller.initSupplierPoolModule();
    };
    
    return Controller;
});
