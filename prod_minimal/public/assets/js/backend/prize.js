define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 添加调试日志
            console.log("=== Prize Page JavaScript Debug ===");
            console.log("Initializing prize table...");
            // 注入当前用户角色与ID（由后端视图渲染）
            window.currentUserId = window.CURRENT_UID || window.currentUserId || 0;
            window.isMerchant = (window.CURRENT_ROLE === 'merchant');
            window.isSupplier = (window.CURRENT_ROLE === 'supplier');
            
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: Fast.api.fixurl('prize/index') + location.search,
                    add_url: Fast.api.fixurl('prize/add') + '?dialog=1',
                    edit_url: Fast.api.fixurl('prize/edit') + '?dialog=1',
                    del_url: Fast.api.fixurl('prize/del'),
                    multi_url: Fast.api.fixurl('prize/multi'),
                    import_url: Fast.api.fixurl('prize/import'),
                    dragsort_url: '', // 禁用拖拽排序功能
                    table: 'prize',
                }
            });
            
            // 初始化表格
            var table = $("#table");

            // 根据角色设置“只看我的”的默认勾选（保证首次加载即按计划筛选）
            try {
                var roleForDefault = window.CURRENT_ROLE || '';
                if (roleForDefault === 'merchant' || roleForDefault === 'supplier') {
                    var onlyMineEl = $('#only-mine-filter');
                    if (onlyMineEl && onlyMineEl.length) {
                        onlyMineEl.prop('checked', true);
                    }
                }
            } catch (e) {
                console.warn('设置只看我的默认行为失败:', e);
            }
            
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

                // 更新总产品数量统计
                var totalCount = data.total || 0;
                $('#total-count').text(totalCount);
                console.log("Updated total product count:", totalCount);

                if (data.rows && data.rows.length > 0) {
                    console.log("First row data:", data.rows[0]);
                    data.rows.forEach(function(row, index) {
                        if (index < 3) { // 只打印前3行避免日志过多
                            console.log("Row " + index + ":", {
                                id: row.id,
                                prize_name: row.prize_name,
                                supplier_user_text: row.supplier_user_text,
                                merchant_user_text: row.merchant_user_text,
                                status: row.status
                            });
                        }
                    });
                }
            });
            
            // 添加加载失败事件调试
            table.on('load-error.bs.table', function (e, status) {
                console.error("=== Table Load Error ===");
                console.error("Status:", status);
                
                // 一次性重试机制
                if (!table.data('retry-once')) {
                    console.log("Attempting one-time retry...");
                    table.data('retry-once', true);
                    setTimeout(function() {
                        table.bootstrapTable('refresh');
                    }, 1000);
                }
            });
            
            // 初始化表格
            table.bootstrapTable({
                url: Fast.api.fixurl('prize/index'),
                pk: 'id',
                sortName: 'id',
                queryParams: function (params) {
                    var filter = JSON.parse(params.filter);
                    var op = JSON.parse(params.op);
                    
                    // 检查当前活动的标签页
                    var activeTab = $('.nav-tabs li.active a').attr('href');
                    console.log("Active tab:", activeTab);
                    
                    // 根据标签页添加过滤条件
                    if (activeTab === '#merchant-pool') {
                        // 我的产品：只显示当前用户的产品
                        params.merchant_only = '1';
                    } else if (activeTab === '#supplier-pool') {
                        // 供应商产品：只显示供应商产品
                        params.supplier_only = '1';
                    }
                    // 全部标签页不添加额外过滤条件，显示所有产品
                    
                    // 如果勾选“只看我的”，按当前角色加入过滤
                    var onlyMine = $('#only-mine-filter').is(':checked');
                    if (onlyMine) {
                        if (window.isMerchant) {
                            params.merchant_only = '1';
                        } else if (window.isSupplier) {
                            params.supplier_only = '1';
                        }
                    }
                    
                    // 添加分润配置筛选参数
                    var profitConfigId = $('#profit-config-filter').val();
                    if (profitConfigId) {
                        params.profit_config_id = profitConfigId;
                    }
                    
                    // 添加调试日志
                    console.log("Query params - filter:", filter);
                    console.log("Query params - op:", op);
                    console.log("Query params - additional filters:", {
                        merchant_only: params.merchant_only,
                        supplier_only: params.supplier_only,
                        profit_config_id: params.profit_config_id
                    });
                    
                    return params;
                },
                responseHandler: function(res) {
                    console.log("Response handler called with:", res);
                    
                    // 处理后端返回的数据格式
                    if (res.code === 1 && res.data) {
                        var result = {
                            total: res.data.total || 0,
                            rows: res.data.rows || []
                        };
                        console.log("Processed response:", result);
                        return result;
                    } else {
                        console.error("Invalid response format:", res);
                        return {
                            total: 0,
                            rows: []
                        };
                    }
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID', width: 80, sortable: true},
                        {field: 'prize_name', title: '奖品名称', operate: 'LIKE', table: table, class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'supplier_user_text', title: '供应商', operate: false},
                        {field: 'merchant_user_text', title: '商家', operate: false},
                        {field: 'original_price_text', title: '原价', operate: 'BETWEEN', sortable: true},
                        {field: 'activity_price_text', title: '活动价', operate: 'BETWEEN', sortable: true},
                        {field: 'stock_quantity', title: '库存数量', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var stockValue = parseInt(value) || 0;
                            var className = '';
                            var icon = '';
                            if (stockValue <= 0) {
                                className = 'text-danger';
                                icon = '<i class="fa fa-exclamation-triangle"></i> ';
                            } else if (stockValue <= 5) {
                                className = 'text-warning';
                                icon = '<i class="fa fa-warning"></i> ';
                            } else {
                                className = 'text-success';
                                icon = '<i class="fa fa-check-circle"></i> ';
                            }
                            return '<span class="' + className + '">' + icon + stockValue + '</span>';
                        }},
                        {field: 'stock_probability', title: '库存概率', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var probValue = parseFloat(value) || 0;
                            return '<span class="label label-primary">' + probValue.toFixed(2) + '</span>';
                        }},
                        {field: 'random_probability', title: '随机概率', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var probValue = parseFloat(value) || 0;
                            return '<span class="label label-info">' + probValue.toFixed(2) + '</span>';
                        }},
                        {field: 'price_pool_display', title: '产品分类', operate: false, formatter: function(value, row, index) {
                            if (!value || value === '未分类') {
                                return '<span class="label label-warning">未分类</span>';
                            }
                            return '<span class="label label-info">' + value + '</span>';
                        }},
                        {field: 'status', title: '状态', searchList: {"0":"禁用","1":"启用"}, formatter: Table.api.formatter.status},
                        {field: 'createtime', title: '创建时间', operate: 'RANGE', addclass: 'datetimerange', autocomplete: false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: '操作', table: table, events: Table.api.events.operate, formatter: Controller.api.mainOperateFormatter}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
            
            // 初始化分润配置下拉框
            Controller.initProfitConfigFilter(table);
            
            // 绑定筛选控件变更刷新
            $(document).on('change', '#profit-config-filter', function() {
                table.bootstrapTable('refresh');
                // 若商家/供应商表格已初始化，同步刷新
                try {
                    var mt = $('#merchant-table');
                    if (mt && mt.data('bootstrap.table')) { mt.bootstrapTable('refresh'); }
                    var st = $('#supplier-table');
                    if (st && st.data('bootstrap.table')) { st.bootstrapTable('refresh'); }
                } catch (e) { console.warn('refresh other tables failed:', e); }
            });
            $(document).on('change', '#only-mine-filter', function() {
                table.bootstrapTable('refresh');
            });
            
            // 管理员批量添加按钮事件绑定
            $(document).on('click', '.btn-batch-add', function() {
                try {
                    var role = window.CURRENT_ROLE || '';
                    if (role !== 'admin') {
                        Toastr.error('仅管理员可用');
                        return;
                    }
                } catch (e) {}
            
                var html = [
                    '<div class="form-horizontal" style="padding:15px 15px 5px 15px;">',
                    '  <div class="form-group">',
                    '    <label class="col-xs-4 control-label">数量</label>',
                    '    <div class="col-xs-8">',
                    '      <input type="number" min="1" max="200" id="batch-add-count" class="form-control" value="16" placeholder="批量创建数量（默认16）" />',
                    '    </div>',
                    '  </div>',
                    '  <div class="form-group">',
                    '    <label class="col-xs-4 control-label">活动价(元)</label>',
                    '    <div class="col-xs-8">',
                    '      <input type="number" step="0.01" min="0" id="batch-add-price" class="form-control" value="39.9" placeholder="活动价（默认39.9）" />',
                    '    </div>',
                    '  </div>',
                    '  <div class="form-group">',
                    '    <label class="col-xs-4 control-label">使用占位图片</label>',
                    '    <div class="col-xs-8">',
                    '      <div class="checkbox" style="margin:0;">',
                    '        <label><input type="checkbox" id="batch-use-fallback-images" /> 复用16张占位图片（/assets/fallback_prizes）</label>',
                    '      </div>',
                    '    </div>',
                    '  </div>',
                    '  <div class="form-group">',
                    '    <label class="col-xs-4 control-label">固定供应商</label>',
                    '    <div class="col-xs-8">',
                    '      <select id="batch-supplier-id" class="form-control">',
                    '        <option value="">不固定（按奇偶分配）</option>',
                    '      </select>',
                    '    </div>',
                    '  </div>',
                    '  <div class="form-group">',
                    '    <label class="col-xs-4 control-label">固定商家</label>',
                    '    <div class="col-xs-8">',
                    '      <select id="batch-merchant-id" class="form-control">',
                    '        <option value="">不固定（按奇偶分配）</option>',
                    '      </select>',
                    '    </div>',
                    '  </div>',
                    '</div>'
                ].join('');
            
                Layer.open({
                    type: 1,
                    area: ['520px', '420px'],
                    title: '批量添加产品',
                    content: html,
                    btn: ['确定', '取消'],
                    success: function(layero){
                        try {
                            // 注入供应商/商家选项
                            var supOptHtml = $('#supplier-list-data').html() || '';
                            var merOptHtml = $('#merchant-list-data').html() || '';
                            if (supOptHtml) { $('#batch-supplier-id', layero).append(supOptHtml); }
                            if (merOptHtml) { $('#batch-merchant-id', layero).append(merOptHtml); }
                        } catch (e) { console.warn('inject options failed:', e); }
                    },
                    yes: function(index) {
                        var count = parseInt($('#batch-add-count').val(), 10);
                        var price = parseFloat($('#batch-add-price').val());
                        if (!count || count <= 0) count = 16;
                        // 修复：无效活动价不再回落到39.9，提示用户并中止
                        if (isNaN(price) || price <= 0) {
                            Toastr.warning('请输入有效的活动价（> 0 且为数字）');
                            return;
                        }
                        var supplierId = parseInt($('#batch-supplier-id').val(), 10) || 0;
                        var merchantId = parseInt($('#batch-merchant-id').val(), 10) || 0;
                        var useFallback = $('#batch-use-fallback-images').is(':checked') ? 1 : 0;
            
                        Fast.api.ajax({
                            url: Fast.api.fixurl('devtools/seedProducts16'),
                            data: {
                                count: count,
                                price: price,
                                supplier_id: supplierId,
                                merchant_id: merchantId,
                                use_fallback_images: useFallback
                            },
                            type: 'GET'
                        }, function(data, ret) {
                            Toastr.success(ret.msg || '批量添加成功');
                            try { table.bootstrapTable('refresh'); } catch (e) {}
                            Layer.close(index);
                            return false;
                        }, function(ret) {
                            Toastr.error(ret.msg || '批量添加失败');
                            return false;
                        });
                    }
                });
            });
            
            // 绑定批量添加到我的产品事件
            $(document).on('click', '.btn-batch-add-to-my-products', function() {
                var ids = Table.api.selectedids(table);
                if (ids.length === 0) {
                    Toastr.warning('请先选择要添加的产品');
                    return;
                }
                
                Layer.confirm('确定要将选中的 ' + ids.length + ' 个产品添加到我的产品吗？', {icon: 3, title: '提示'}, function(index) {
                    Fast.api.ajax({
                        url: 'prize/batchAddToMyProducts',
                        data: {prize_ids: ids},
                        type: 'POST'
                    }, function(data, ret) {
                        Layer.close(index);
                        Toastr.success(ret.msg);
                        table.bootstrapTable('refresh');
                        // 刷新我的产品和供应商产品标签页
                        if (typeof Controller.initMerchantTable === 'function') {
                            Controller.initMerchantTable();
                        }
                        if (typeof Controller.initSupplierTable === 'function') {
                            Controller.initSupplierTable();
                        }
                    }, function(data, ret) {
                        Layer.close(index);
                        Toastr.error(ret.msg);
                    });
                });
            });
            
            // 绑定分润配置关联事件
            $(document).on('click', '.btn-profit-association', function() {
                var ids = Table.api.selectedids(table);
                if (ids.length !== 1) {
                    Toastr.error('请选择一个奖品查看分润配置关联');
                    return;
                }
                Controller.api.showProfitAssociationModal(ids[0]);
            });

            // 绑定批量分润管理事件
            $(document).on('click', '.btn-batch-profit-manage', function() {
                var ids = Table.api.selectedids(table);
                if (ids.length === 0) {
                    Toastr.error('请选择要管理的奖品');
                    return;
                }
                Controller.api.showBatchProfitManageModal(ids);
            });

            // 绑定数据一致性检查事件
            $(document).on('click', '.btn-check-consistency', function() {
                Layer.confirm('确定要执行数据一致性检查吗？此操作会检查所有配置的数据一致性并尝试自动修复问题。', {
                    icon: 3,
                    title: '数据一致性检查'
                }, function(index) {
                    Layer.close(index);
                    
                    // 显示加载提示
                    var loadingIndex = Layer.load(1, {
                        shade: [0.3, '#000']
                    });
                    
                    // 发送检查请求
                    Fast.api.ajax({
                        url: Fast.api.fixurl('prize/checkConsistency'),
                        type: 'POST'
                    }, function(data, ret) {
                        Layer.close(loadingIndex);
                        
                        if (ret.code === 1) {
                            var message = ret.msg;
                            var resultData = ret.data || {};
                            
                            // 构建详细信息
                            var detailHtml = '<div style="max-height: 400px; overflow-y: auto;">';
                            detailHtml += '<p><strong>' + message + '</strong></p>';
                            
                            if (resultData.issues && resultData.issues.length > 0) {
                                detailHtml += '<h4>发现的问题：</h4><ul>';
                                resultData.issues.forEach(function(issue) {
                                    detailHtml += '<li>' + issue + '</li>';
                                });
                                detailHtml += '</ul>';
                            }
                            
                            if (resultData.fixed && resultData.fixed.length > 0) {
                                detailHtml += '<h4>已修复的问题：</h4><ul>';
                                resultData.fixed.forEach(function(fix) {
                                    detailHtml += '<li style="color: green;">' + fix + '</li>';
                                });
                                detailHtml += '</ul>';
                            }
                            
                            if (resultData.summary && Object.keys(resultData.summary).length > 0) {
                                detailHtml += '<h4>检查摘要：</h4><ul>';
                                Object.keys(resultData.summary).forEach(function(key) {
                                    detailHtml += '<li>' + key + ': ' + resultData.summary[key] + '</li>';
                                });
                                detailHtml += '</ul>';
                            }
                            
                            detailHtml += '</div>';
                            
                            Layer.alert(detailHtml, {
                                title: '数据一致性检查结果',
                                area: ['600px', '500px'],
                                btn: ['确定']
                            });
                            
                            // 刷新表格
                            table.bootstrapTable('refresh');
                        } else {
                            Toastr.error(ret.msg || '数据一致性检查失败');
                        }
                    }, function(data, ret) {
                        Layer.close(loadingIndex);
                        Toastr.error(ret.msg || '数据一致性检查请求失败');
                    });
                });
            });
            
            // 加载产品分类统计（已停用低/中/高视图）
            // Controller.api.loadPriceRangeStats();
            
            // 绑定Tab切换事件
            $('a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
                var target = $(e.target).attr("href");
                console.log("Tab switched to:", target);
                
                if (target === '#one') {
                    // 全部标签页：刷新主表格
                    console.log("Refreshing main table for 'All' tab...");
                    table.bootstrapTable('refresh');
                } else if (target === '#merchant-pool') {
                    console.log("Initializing merchant product table...");
                    Controller.initMerchantTable();
                } else if (target === '#supplier-pool') {
                    console.log("Initializing supplier product table...");
                    Controller.initSupplierTable();
                }
            });
            
            // 额外绑定自定义标签页的点击事件（防止Bootstrap事件失效）
            $('a[href="#merchant-pool"], a[href="#supplier-pool"]').on('click', function(e) {
                var target = $(this).attr("href");
                console.log("Direct click on tab:", target);
                
                // 延迟执行，确保标签页切换完成
                setTimeout(function() {
                    if (target === '#merchant-pool') {
                        console.log("Direct initializing merchant product table...");
                        Controller.initMerchantTable();
                    } else if (target === '#supplier-pool') {
                        console.log("Direct initializing supplier product table...");
                        Controller.initSupplierTable();
                    }
                }, 100);
            });
        },
        
        // 初始化我的产品表格
        initMerchantTable: function() {
            var merchantTable = $('#merchant-table');
            
            // 如果表格已经初始化，先销毁
            if (merchantTable.data('bootstrap.table')) {
                merchantTable.bootstrapTable('destroy');
            }
            
            // 初始化商家产品表格
            merchantTable.bootstrapTable({
                url: Fast.api.fixurl('prize/index'),
                method: 'get',
                toolbar: '#merchant-toolbar',
                pk: 'id',
                sortName: 'id',
                sortOrder: 'desc',
                sidePagination: 'server',
                pagination: true,
                pageSize: 10,
                pageList: [10, 20, 50, 100],
                search: true,
                searchFormVisible: false,
                showRefresh: true,
                showToggle: true,
                showColumns: true,
                showExport: true,
                clickToSelect: true,
                queryParams: function(params) {
                    // 添加商家产品过滤参数
                    params.merchant_only = '1';
                    // 分润配置筛选
                    var profitConfigId = $('#profit-config-filter').val();
                    if (profitConfigId) {
                        params.profit_config_id = profitConfigId;
                    }
                    return params;
                },
                responseHandler: function(res) {
                    if (res && res.data && res.data.rows) {
                        return {
                            total: res.data.total || 0,
                            rows: res.data.rows || []
                        };
                    }
                    return { total: 0, rows: [] };
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID', width: 80, sortable: true},
                        {field: 'prize_name', title: '奖品名称', operate: 'LIKE', class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'original_price_text', title: '原价', operate: 'BETWEEN', sortable: true},
                        {field: 'activity_price_text', title: '活动价', operate: 'BETWEEN', sortable: true},
                        {field: 'stock_quantity', title: '库存数量', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var stockValue = parseInt(value) || 0;
                            var className = '';
                            var icon = '';
                            if (stockValue <= 0) {
                                className = 'text-danger';
                                icon = '<i class="fa fa-exclamation-triangle"></i> ';
                            } else if (stockValue <= 5) {
                                className = 'text-warning';
                                icon = '<i class="fa fa-warning"></i> ';
                            } else {
                                className = 'text-success';
                                icon = '<i class="fa fa-check-circle"></i> ';
                            }
                            return '<span class="' + className + '">' + icon + stockValue + '</span>';
                        }},
                        {field: 'stock_probability', title: '库存概率', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var probValue = parseFloat(value) || 0;
                            return '<span class="label label-primary">' + probValue.toFixed(2) + '</span>';
                        }},
                        {field: 'random_probability', title: '随机概率', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var probValue = parseFloat(value) || 0;
                            return '<span class="label label-info">' + probValue.toFixed(2) + '</span>';
                        }},
                        {field: 'price_pool_display', title: '产品分类', operate: false, formatter: function(value, row, index) {
                            if (!value || value === '未分类') {
                                return '<span class="label label-warning">未分类</span>';
                            }
                            return '<span class="label label-info">' + value + '</span>';
                        }},
                        {field: 'status', title: '状态', searchList: {"0":"禁用","1":"启用"}, formatter: Table.api.formatter.status},
                        {field: 'createtime', title: '创建时间', operate: 'RANGE', addclass: 'datetimerange', autocomplete: false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: '操作', table: merchantTable, events: Table.api.events.operate, formatter: Controller.api.merchantOperateFormatter}
                    ]
                ]
            });
            
            // 添加load-success事件处理
            merchantTable.on('load-success.bs.table', function (e, data) {
                var totalCount = data.total || 0;
                $('#merchant-count').text(totalCount);
                console.log("Updated merchant product count:", totalCount);
            });
            
            // 绑定事件
            Table.api.bindevent(merchantTable);
        },

        // 初始化供应商产品表格
        initSupplierTable: function() {
            var supplierTable = $('#supplier-table');
            
            // 如果表格已经初始化，先销毁
            if (supplierTable.data('bootstrap.table')) {
                supplierTable.bootstrapTable('destroy');
            }
            
            // 初始化供应商产品表格
            supplierTable.bootstrapTable({
                url: Fast.api.fixurl('prize/index'),
                method: 'get',
                toolbar: '#supplier-toolbar',
                pk: 'id',
                sortName: 'id',
                sortOrder: 'desc',
                sidePagination: 'server',
                pagination: true,
                pageSize: 10,
                pageList: [10, 20, 50, 100],
                search: true,
                searchFormVisible: false,
                showRefresh: true,
                showToggle: true,
                showColumns: true,
                showExport: true,
                clickToSelect: true,
                queryParams: function(params) {
                    // 添加供应商产品过滤参数
                    params.supplier_only = '1';
                    // 分润配置筛选
                    var profitConfigId = $('#profit-config-filter').val();
                    if (profitConfigId) {
                        params.profit_config_id = profitConfigId;
                    }
                    // 仅看启用筛选
                    var onlyEnabled = $('#supplier-enabled-only').is(':checked');
                    if (onlyEnabled) {
                        params.status = '1';
                    }
                    return params;
                },
                responseHandler: function(res) {
                    if (res && res.data && res.data.rows) {
                        return {
                            total: res.data.total || 0,
                            rows: res.data.rows || []
                        };
                    }
                    return { total: 0, rows: [] };
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID', width: 80, sortable: true},
                        {field: 'prize_name', title: '奖品名称', operate: 'LIKE', class: 'autocontent', formatter: Table.api.formatter.content},
                        {field: 'supplier_user_text', title: '供应商', operate: false},
                        {field: 'original_price_text', title: '原价', operate: 'BETWEEN', sortable: true},
                        {field: 'activity_price_text', title: '活动价', operate: 'BETWEEN', sortable: true},
                        {field: 'stock_quantity', title: '库存数量', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var stockValue = parseInt(value) || 0;
                            var className = '';
                            var icon = '';
                            if (stockValue <= 0) {
                                className = 'text-danger';
                                icon = '<i class="fa fa-exclamation-triangle"></i> ';
                            } else if (stockValue <= 5) {
                                className = 'text-warning';
                                icon = '<i class="fa fa-warning"></i> ';
                            } else {
                                className = 'text-success';
                                icon = '<i class="fa fa-check-circle"></i> ';
                            }
                            return '<span class="' + className + '">' + icon + stockValue + '</span>';
                        }},
                        {field: 'stock_probability', title: '库存概率', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var probValue = parseFloat(value) || 0;
                            return '<span class="label label-primary">' + probValue.toFixed(2) + '</span>';
                        }},
                        {field: 'random_probability', title: '随机概率', operate: 'BETWEEN', sortable: true, formatter: function(value, row, index) {
                            var probValue = parseFloat(value) || 0;
                            return '<span class="label label-info">' + probValue.toFixed(2) + '</span>';
                        }},
                        {field: 'price_pool_display', title: '价格池', operate: false, formatter: function(value, row, index) {
                            if (!value || value === '未分类') {
                                return '<span class="label label-warning">未分类</span>';
                            }
                            return '<span class="label label-info">' + value + '</span>';
                        }},
                        {field: 'status', title: '状态', searchList: {"0":"禁用","1":"启用"}, formatter: Table.api.formatter.status},
                        {field: 'createtime', title: '创建时间', operate: 'RANGE', addclass: 'datetimerange', autocomplete: false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: '操作', table: supplierTable, events: {
                            'click .btn-use-supplier-product': function (e, value, row, index) {
                                e.stopPropagation();
                                Controller.api.useSupplierProduct(row);
                            }
                        }, formatter: function(value, row, index) {
                            // 角色与归属判断：供应商/管理员管理自己的产品，其他角色提供“使用”按钮
                            try {
                                var role = window.CURRENT_ROLE || '';
                                var isSupplier = (role === 'supplier');
                                var isAdmin = (role === 'admin' || role === 'superadmin');
                                var currentUid = window.CURRENT_UID || 0;
                                var ownerSupplierId = row.supplier_user_id || 0;
                                var isOwner = (isSupplier && currentUid && currentUid == ownerSupplierId);
                                if (isOwner || isAdmin) {
                                    return Table.api.formatter.operate.call(this, value, row, index);
                                }
                            } catch (e) { console.warn('operate role check failed:', e); }
                            var html = [];
                            html.push('<a href="javascript:;" class="btn btn-info btn-xs btn-use-supplier-product" title="使用此产品"><i class="fa fa-plus-circle"></i> 使用</a>');
                            return html.join(' ');
                        }}
                    ]
                ]
            });
            
            // 添加load-success事件处理
            supplierTable.on('load-success.bs.table', function (e, data) {
                var totalCount = data.total || 0;
                $('#supplier-count').text(totalCount);
                console.log("Updated supplier product count:", totalCount);
            });
            
            // 绑定事件
            Table.api.bindevent(supplierTable);

            // 供应商筛选控件刷新
            $(document).off('change.supplierEnabledOnly').on('change.supplierEnabledOnly', '#supplier-enabled-only', function(){
                supplierTable.bootstrapTable('refresh');
            });
            $(document).off('click.supplierRefresh').on('click.supplierRefresh', '#supplier-refresh', function(){
                supplierTable.bootstrapTable('refresh');
            });
        },
        
        add: function () {
            Controller.api.bindevent();
            Controller.api.bindPricePoolPreview();
        },
        edit: function () {
            Controller.api.bindevent();
            Controller.api.bindPricePoolPreview();
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            },
            
            // 使用供应商产品
            useSupplierProduct: function(row) {
                Layer.confirm('确定要使用供应商产品 "' + row.prize_name + '" 吗？<br><small class="text-muted">使用后将复制该产品到您的产品库中</small>', {
                    icon: 3, 
                    title: '使用供应商产品',
                    area: ['400px', '200px']
                }, function(index) {
                    Fast.api.ajax({
                        url: 'prize/useSupplierProduct',
                        data: {supplier_prize_id: row.id},
                        type: 'POST'
                    }, function(data, ret) {
                        Layer.close(index);
                        Toastr.success(ret.msg);
                        
                        // 刷新当前表格
                        var activeTab = $('.nav-tabs li.active a').attr('href');
                        if (activeTab === '#supplier-pool') {
                            $('#supplier-table').bootstrapTable('refresh');
                        }
                        
                        // 如果我的产品标签页已经初始化，也刷新它
                        if ($('#merchant-table').data('bootstrap.table')) {
                            $('#merchant-table').bootstrapTable('refresh');
                        }
                    }, function(data, ret) {
                        Layer.close(index);
                        Toastr.error(ret.msg);
                    });
                });
            },
            
            // 商家产品操作列formatter - 防止商家编辑供应商产品
            merchantOperateFormatter: function(value, row, index) {
                // 获取标准的操作按钮
                var operate = Table.api.formatter.operate.call(this, value, row, index);
                
                // 检查当前用户角色和产品所有者
                var isMerchant = window.isMerchant || false;
                var isSupplierProduct = row.supplier_user_id && row.supplier_user_id != window.currentUserId;
                
                // 如果是商家且这是供应商产品，则禁用编辑和删除按钮
                if (isMerchant && isSupplierProduct) {
                    // 移除编辑和删除按钮，只保留查看按钮
                    operate = operate.replace(/class="btn[^"]*btn-xs[^"]*btn-success[^"]*"[^>]*data-operate="edit"[^>]*>/g, 'class="btn btn-xs btn-success disabled" title="供应商产品不可编辑" disabled>');
                    operate = operate.replace(/class="btn[^"]*btn-xs[^"]*btn-danger[^"]*"[^>]*data-operate="del"[^>]*>/g, 'class="btn btn-xs btn-danger disabled" title="供应商产品不可删除" disabled>');
                    
                    // 添加提示信息
                    operate += '<br><small class="text-muted">供应商产品</small>';
                }
                
                return operate;
            },

            // 主表操作列formatter - 根据当前角色与所有权限制编辑/删除
            mainOperateFormatter: function(value, row, index) {
                var operate = Table.api.formatter.operate.call(this, value, row, index);
                var role = window.CURRENT_ROLE || '';
                var uid = window.currentUserId || 0;
                var isAdmin = (role === 'admin' || role === '');
                var isOwner = false;
                
                if (isAdmin) {
                    isOwner = true;
                } else if (role === 'merchant') {
                    isOwner = (row.merchant_user_id && parseInt(row.merchant_user_id) === parseInt(uid));
                } else if (role === 'supplier') {
                    isOwner = (row.supplier_user_id && parseInt(row.supplier_user_id) === parseInt(uid));
                }
                
                // 非所有者：禁用编辑与删除
                if (!isOwner) {
                    operate = operate.replace(/class="btn[^"]*btn-xs[^"]*btn-success[^"]*"[^>]*data-operate="edit"[^>]*>/g, 'class="btn btn-xs btn-success disabled" title="非所有者不可编辑" disabled>');
                    operate = operate.replace(/class="btn[^"]*btn-xs[^"]*btn-danger[^"]*"[^>]*data-operate="del"[^>]*>/g, 'class="btn btn-xs btn-danger disabled" title="非所有者不可删除" disabled>');
                }
                
                return operate;
            },
            
            // 获取价格区间分类信息
            getPriceRangeCategory: function(activityPrice) {
                var price = parseFloat(activityPrice) || 0;
                
                if (price <= 5.00) {
                    return {
                        category: 'low',
                        name: '低价池',
                        range: '¥0.01 - ¥5.00',
                        color: 'success',
                        icon: 'fa-arrow-down'
                    };
                } else if (price <= 50.00) {
                    return {
                        category: 'medium',
                        name: '中价池',
                        range: '¥5.01 - ¥50.00',
                        color: 'warning',
                        icon: 'fa-minus'
                    };
                } else {
                    return {
                        category: 'high',
                        name: '高价池',
                        range: '¥50.01 以上',
                        color: 'danger',
                        icon: 'fa-arrow-up'
                    };
                }
            },
            bindPricePoolPreview: function() {
                // 监听活动价格输入变化
                $(document).on('input', 'input[name="activity_price"]', function() {
                    var activityPrice = $(this).val();
                    if (activityPrice && parseFloat(activityPrice) > 0) {
                        // 预览价格池分类
                        Fast.api.ajax({
                            url: 'prize/previewPricePool',
                            data: {activity_price: activityPrice},
                            type: 'GET'
                        }, function(data, ret) {
                            // 显示预览结果
                            var categoryInfo = data.price_range_category || {};
                            var previewHtml = '<div class="alert alert-info" style="margin-top: 10px;">' +
                                '<i class="fa fa-info-circle"></i> 价格池预览: ' + 
                                (data.price_pool_name || '未分类') + '<br>' +
                                '<small class="text-' + (categoryInfo.color || 'muted') + '">' +
                                '<i class="fa ' + (categoryInfo.icon || 'fa-question') + '"></i> ' + 
                                (categoryInfo.name || '未分类') + ' (' + (categoryInfo.range || '') + ')' +
                                '</small>' +
                                '</div>';
                            
                            // 移除之前的预览
                            $('input[name="activity_price"]').parent().find('.alert').remove();
                            // 添加新的预览
                            $('input[name="activity_price"]').parent().append(previewHtml);
                        }, function(data, ret) {
                            // 移除预览
                            $('input[name="activity_price"]').parent().find('.alert').remove();
                        });
                    } else {
                        // 移除预览
                        $('input[name="activity_price"]').parent().find('.alert').remove();
                    }
                });
            },
            
            // 加载价格区间统计（禁用）：不再渲染低/中/高视图
             loadPriceRangeStats: function() {
                 try {
                     // 清理任何遗留的统计渲染并隐藏工具栏统计区
                     $('.price-range-stats').remove();
                     $('#price-range-stats').hide();
                 } catch (e) {
                     console.warn('price-range-stats cleanup warning:', e);
                 }
             },
             
             // 显示分润配置关联模态框
             showProfitAssociationModal: function(prizeId) {
                 Fast.api.ajax({
                     url: 'prize/getProfitAssociation',
                     data: {prize_id: prizeId},
                     type: 'GET'
                 }, function(data, ret) {
                     var modalHtml = '<div class="modal fade" id="profit-association-modal" tabindex="-1">' +
                         '<div class="modal-dialog modal-lg">' +
                         '<div class="modal-content">' +
                         '<div class="modal-header">' +
                         '<button type="button" class="close" data-dismiss="modal">&times;</button>' +
                         '<h4 class="modal-title">分润配置关联 - ' + data.prize_name + '</h4>' +
                         '</div>' +
                         '<div class="modal-body">' +
                         '<div class="row">' +
                         '<div class="col-md-6">' +
                         '<h5>当前分润配置</h5>' +
                         '<div class="panel panel-default">' +
                         '<div class="panel-body">' +
                         '<p><strong>配置名称:</strong> ' + (data.profit_config_name || '未配置') + '</p>' +
                         '<p><strong>分润比例:</strong> ' + (data.profit_ratio || '0') + '%</p>' +
                         '<p><strong>配置状态:</strong> ' + (data.profit_status ? '<span class="label label-success">启用</span>' : '<span class="label label-default">禁用</span>') + '</p>' +
                         '</div>' +
                         '</div>' +
                         '</div>' +
                         '<div class="col-md-6">' +
                         '<h5>可用分润配置</h5>' +
                         '<select class="form-control" id="profit-config-select">' +
                         '<option value="">请选择分润配置</option>';
                     
                     if (data.available_configs && data.available_configs.length > 0) {
                         data.available_configs.forEach(function(config) {
                             modalHtml += '<option value="' + config.id + '">' + config.name + ' (' + config.ratio + '%)</option>';
                         });
                     }
                     
                     modalHtml += '</select>' +
                         '<button type="button" class="btn btn-primary" style="margin-top: 10px;" onclick="Controller.api.updateProfitAssociation(' + prizeId + ')">更新关联</button>' +
                         '</div>' +
                         '</div>' +
                         '</div>' +
                         '<div class="modal-footer">' +
                         '<button type="button" class="btn btn-default" data-dismiss="modal">关闭</button>' +
                         '</div>' +
                         '</div>' +
                         '</div>' +
                         '</div>';
                     
                     $('body').append(modalHtml);
                     $('#profit-association-modal').modal('show');
                     
                     $('#profit-association-modal').on('hidden.bs.modal', function() {
                         $(this).remove();
                     });
                 }, function(data, ret) {
                     Toastr.error(ret.msg);
                 });
             },
             
             // 更新分润配置关联
             updateProfitAssociation: function(prizeId) {
                 var configId = $('#profit-config-select').val();
                 if (!configId) {
                     Toastr.warning('请选择分润配置');
                     return;
                 }
                 
                 Fast.api.ajax({
                     url: 'prize/updateProfitAssociation',
                     data: {
                         prize_id: prizeId,
                         profit_config_id: configId
                     },
                     type: 'POST'
                 }, function(data, ret) {
                     Toastr.success(ret.msg);
                     $('#profit-association-modal').modal('hide');
                     $('#table').bootstrapTable('refresh');
                 }, function(data, ret) {
                     Toastr.error(ret.msg);
                 });
             },
             
             // 显示批量分润管理模态框
             showBatchProfitManageModal: function(prizeIds) {
                 Fast.api.ajax({
                     url: 'prize/getBatchProfitManageData',
                     data: {prize_ids: prizeIds},
                     type: 'POST'
                 }, function(data, ret) {
                     var modalHtml = '<div class="modal fade" id="batch-profit-manage-modal" tabindex="-1">' +
                         '<div class="modal-dialog modal-lg">' +
                         '<div class="modal-content">' +
                         '<div class="modal-header">' +
                         '<button type="button" class="close" data-dismiss="modal">&times;</button>' +
                         '<h4 class="modal-title">批量分润管理 (' + prizeIds.length + '个奖品)</h4>' +
                         '</div>' +
                         '<div class="modal-body">' +
                         '<div class="form-group">' +
                         '<label>选择分润配置:</label>' +
                         '<select class="form-control" id="batch-profit-config-select">' +
                         '<option value="">请选择分润配置</option>';
                     
                     if (data.available_configs && data.available_configs.length > 0) {
                         data.available_configs.forEach(function(config) {
                             modalHtml += '<option value="' + config.id + '">' + config.name + ' (' + config.ratio + '%)</option>';
                         });
                     }
                     
                     modalHtml += '</select>' +
                         '</div>' +
                         '<div class="form-group">' +
                         '<label>操作类型:</label>' +
                         '<div class="radio">' +
                         '<label><input type="radio" name="batch_action" value="associate" checked> 关联分润配置</label>' +
                         '</div>' +
                         '<div class="radio">' +
                         '<label><input type="radio" name="batch_action" value="remove"> 移除分润配置</label>' +
                         '</div>' +
                         '</div>' +
                         '<div class="alert alert-info">' +
                         '<i class="fa fa-info-circle"></i> 将对选中的 ' + prizeIds.length + ' 个奖品执行批量分润管理操作' +
                         '</div>' +
                         '</div>' +
                         '<div class="modal-footer">' +
                         '<button type="button" class="btn btn-default" data-dismiss="modal">取消</button>' +
                         '<button type="button" class="btn btn-primary" onclick="Controller.api.executeBatchProfitManage([' + prizeIds.join(',') + '])">执行操作</button>' +
                         '</div>' +
                         '</div>' +
                         '</div>' +
                         '</div>';
                     
                     $('body').append(modalHtml);
                     $('#batch-profit-manage-modal').modal('show');
                     
                     $('#batch-profit-manage-modal').on('hidden.bs.modal', function() {
                         $(this).remove();
                     });
                 }, function(data, ret) {
                     Toastr.error(ret.msg);
                 });
             },
             
             // 执行批量分润管理
             executeBatchProfitManage: function(prizeIds) {
                 var action = $('input[name="batch_action"]:checked').val();
                 var configId = $('#batch-profit-config-select').val();
                 
                 if (action === 'associate' && !configId) {
                     Toastr.warning('请选择分润配置');
                     return;
                 }
                 
                 Fast.api.ajax({
                     url: 'prize/batchProfitManage',
                     data: {
                         prize_ids: prizeIds,
                         action: action,
                         profit_config_id: configId
                     },
                     type: 'POST'
                 }, function(data, ret) {
                     Toastr.success(ret.msg);
                     $('#batch-profit-manage-modal').modal('hide');
                     $('#table').bootstrapTable('refresh');
                 }, function(data, ret) {
                     Toastr.error(ret.msg);
                 });
             }
        },
        
        // 初始化分润配置筛选器
        initProfitConfigFilter: function(table) {
            console.log('=== 开始初始化分润配置筛选器 ===');
            
            // 检查下拉框是否已经初始化过，避免重复初始化
            var select = $('#profit-config-filter');
            var filterContainer = select.closest('.form-group');
            console.log('找到下拉框元素:', select.length);
            
            if (select.data('initialized') || select.data('initializing')) {
                console.log('下拉框已初始化或正在初始化，跳过');
                return;
            }
            
            // 标记正在初始化，防止重复调用
            select.data('initializing', true);
            console.log('开始获取分润配置数据...');
            
            // 获取分润配置列表
            Fast.api.ajax({
                url: 'prize/getProfitConfigs',
                type: 'GET'
            }, function(data, ret) {
                console.log('获取分润配置成功:', ret);
                console.log('数据:', data);
                
                // 检查是否有权限访问分润配置
                if (ret.code === 1) {
                    // 有权限，显示筛选器
                    filterContainer.show();
            select.empty().append('<option value="">全部抽奖价格分类</option>');
                    
                    if (data && data.length > 0) {
                        console.log('开始添加选项，数据长度:', data.length);
                        data.forEach(function(config, index) {
                            var productCount = parseInt(config.product_count) || 0;
                            var displayText = config.config_name + ' (¥' + parseFloat(config.lottery_amount).toFixed(2) + ') [' + productCount + '个产品]';
                            select.append('<option value="' + config.id + '">' + displayText + '</option>');
                            
                            if (index < 3) { // 只打印前3个避免日志过多
                                console.log('添加选项 ' + index + ':', displayText);
                            }
                        });
                        console.log('所有选项添加完成');
                    } else {
                        console.log('没有数据或数据为空');
                    }
                    
                    // 绑定筛选事件（先解绑避免重复绑定）
                    select.off('change.profitFilter').on('change.profitFilter', function() {
                        var configId = $(this).val();
                        console.log('Selected profit config:', configId);
                        
                        // 刷新表格，添加分润配置筛选参数
                        table.bootstrapTable('refresh', {
                            query: {
                                profit_config_id: configId
                            }
                        });
                    });
                } else {
                    // 无权限，隐藏筛选器
                    console.log('用户无权限访问分润配置，隐藏筛选器');
                    filterContainer.hide();
                }
                
                // 标记为已初始化，清除初始化中标记
                select.data('initialized', true);
                select.removeData('initializing');
                console.log('下拉框初始化完成');
                
            }, function(data, ret) {
                console.error('获取分润配置失败:', ret);
                console.error('错误数据:', data);
                
                // 根据错误类型处理
                if (ret.code === 0 && ret.msg && ret.msg.indexOf('权限') !== -1) {
                    // 权限不足，隐藏筛选器，不显示错误提示
                    console.log('权限不足，隐藏分润配置筛选器');
                    filterContainer.hide();
                } else {
                    // 其他错误，显示错误提示
                    Toastr.error('获取分润配置失败: ' + ret.msg);
                }
                
                // 失败时也要清除初始化中标记
                select.removeData('initializing');
            });
        }
    };
    
    // 全局函数，供HTML调用
    window.refreshMerchantPool = function() {
        if (typeof Controller.initMerchantTable === 'function') {
            Controller.initMerchantTable();
        }
    };
    
    window.refreshSupplierPool = function() {
        if (typeof Controller.initSupplierTable === 'function') {
            Controller.initSupplierTable();
        }
    };
    
    return Controller;
});
