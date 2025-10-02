define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {
// 设备管理 - 奖品选择器 (纯原生JS版本)
var DevicePrizeSelector = {
    // 显示奖品选择器弹窗
    showPrizeSelector: function(supplierUserIds, callback, options) {
        var self = this;
        options = options || {};
        
        // 缓存当前调用参数，供筛选与刷新复用
        self.currentSupplierUserIds = supplierUserIds;
        self.currentCallback = callback;
        self.currentOptions = options;
        
        // 获取奖品数据
        var xhr = new XMLHttpRequest();
        var url = Fast.api.fixurl('api/jiangpin/getJiangpinList');
        var params = [];
        
        if (supplierUserIds && supplierUserIds.length > 0) {
            params.push('supplier_user_ids=' + encodeURIComponent(JSON.stringify(supplierUserIds)));
        }
        
        // 添加价格筛选参数
        if (options.minPrice) {
            params.push('min_price=' + encodeURIComponent(options.minPrice));
        }
        if (options.maxPrice) {
            params.push('max_price=' + encodeURIComponent(options.maxPrice));
        }
        if (options.merchantId) {
            params.push('merchant_id=' + encodeURIComponent(options.merchantId));
        }
        
        if (params.length > 0) {
            url += '?' + params.join('&');
        }
        
        xhr.open('GET', url, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.onreadystatechange = function() {
            if (xhr.readyState === 4) {
                if (xhr.status === 200) {
                    var response = JSON.parse(xhr.responseText);
                    if (response.code === 1 && response.data) {
                        self.renderPrizeModal(response.data, callback, options, supplierUserIds);
                    } else {
                        alert('获取奖品列表失败: ' + (response.msg || '未知错误'));
                    }
                } else {
                    alert('网络请求失败');
                }
            }
        };
        xhr.send();
    },
    
    // 渲染奖品选择弹窗
    renderPrizeModal: function(data, callback, options, supplierUserIds) {
        var self = this;
        options = options || {};
        
        // 创建弹窗HTML
        var modalHtml = '<div class="modal fade" id="prizeModal" tabindex="-1" style="z-index: 999999;">';
        modalHtml += '<div class="modal-dialog modal-lg">';
        modalHtml += '<div class="modal-content">';
        modalHtml += '<div class="modal-header">';
        modalHtml += '<button type="button" class="close" onclick="DevicePrizeSelector.closeModal()">&times;</button>';
        modalHtml += '<h4 class="modal-title"><i class="fa fa-gift"></i> 选择奖品</h4>';
        modalHtml += '</div>';
        modalHtml += '<div class="modal-body">';
        
        // 价格筛选区域
        modalHtml += '<div class="row" style="margin-bottom: 15px;">';
        modalHtml += '<div class="col-md-12">';
        modalHtml += '<div class="panel panel-default">';
        modalHtml += '<div class="panel-heading">';
        modalHtml += '<h5 class="panel-title"><i class="fa fa-filter"></i> 价格筛选</h5>';
        modalHtml += '</div>';
        modalHtml += '<div class="panel-body">';
        modalHtml += '<div class="row">';
        modalHtml += '<div class="col-md-3">';
        modalHtml += '<label>最低价格:</label>';
        modalHtml += '<input type="number" id="minPriceFilter" class="form-control" placeholder="0" value="' + (options.minPrice || '') + '" min="0" step="0.01">';
        modalHtml += '</div>';
        modalHtml += '<div class="col-md-3">';
        modalHtml += '<label>最高价格:</label>';
        modalHtml += '<input type="number" id="maxPriceFilter" class="form-control" placeholder="999999" value="' + (options.maxPrice || '') + '" min="0" step="0.01">';
        modalHtml += '</div>';
        modalHtml += '<div class="col-md-3">';
        modalHtml += '<label>&nbsp;</label><br>';
        modalHtml += '<button type="button" class="btn btn-primary" onclick="DevicePrizeSelector.applyPriceFilter()">应用筛选</button>';
        modalHtml += '</div>';
        modalHtml += '<div class="col-md-3">';
        modalHtml += '<label>&nbsp;</label><br>';
        modalHtml += '<button type="button" class="btn btn-default" onclick="DevicePrizeSelector.clearPriceFilter()">清除筛选</button>';
        modalHtml += '</div>';
        modalHtml += '</div>';
        modalHtml += '</div>';
        modalHtml += '</div>';
        modalHtml += '</div>';
        
        // 奖品列表和水果机格子
        modalHtml += '<div class="row">';
        
        // 左侧奖品列表区域
        modalHtml += '<div class="col-md-8">';
        
        // 供应商奖品标签页
        if (data.supplier_groups && data.supplier_groups.length > 0) {
            modalHtml += '<div class="panel panel-primary">';
            modalHtml += '<div class="panel-heading">';
            modalHtml += '<h5 class="panel-title"><i class="fa fa-industry"></i> 供应商奖品 (' + data.total_supplier_prizes + '个)</h5>';
            modalHtml += '</div>';
            modalHtml += '<div class="panel-body">';
            
            // 供应商标签页
            modalHtml += '<ul class="nav nav-tabs" role="tablist">';
            data.supplier_groups.forEach(function(group, index) {
                var activeClass = index === 0 ? 'active' : '';
                modalHtml += '<li role="presentation" class="' + activeClass + '">';
                modalHtml += '<a href="#supplier-' + group.supplier_id + '" role="tab" data-toggle="tab">';
                modalHtml += group.supplier_name + ' (' + group.prizes.length + ')';
                modalHtml += '</a>';
                modalHtml += '</li>';
            });
            modalHtml += '</ul>';
            
            // 供应商奖品内容
            modalHtml += '<div class="tab-content" style="margin-top: 10px;">';
            data.supplier_groups.forEach(function(group, index) {
                var activeClass = index === 0 ? 'active' : '';
                modalHtml += '<div role="tabpanel" class="tab-pane ' + activeClass + '" id="supplier-' + group.supplier_id + '">';
                modalHtml += '<div class="table-responsive">';
                modalHtml += '<table class="table table-striped table-hover">';
                modalHtml += '<thead>';
                modalHtml += '<tr>';
                modalHtml += '<th width="40"><input type="checkbox" class="supplier-select-all" data-supplier="' + group.supplier_id + '"></th>';
                modalHtml += '<th>奖品名称</th>';
                modalHtml += '<th>原价</th>';
                modalHtml += '<th>活动价</th>';
                modalHtml += '<th>图片</th>';
                modalHtml += '</tr>';
                modalHtml += '</thead>';
                modalHtml += '<tbody>';
                
                group.prizes.forEach(function(prize) {
                    modalHtml += '<tr>';
                    modalHtml += '<td><input type="checkbox" class="prize-checkbox" data-prize=\'' + JSON.stringify(prize) + '\'></td>';
                    modalHtml += '<td>' + (prize.prize_name || '') + '</td>';
                    modalHtml += '<td>¥' + (prize.original_price || 0) + '</td>';
                    modalHtml += '<td><strong style="color: #d9534f;">¥' + (prize.activity_price || 0) + '</strong></td>';
                    modalHtml += '<td>';
                    if (prize.image) {
                        modalHtml += '<img src="' + prize.image + '" style="width: 40px; height: 40px; object-fit: cover;" alt="奖品图片">';
                    } else {
                        modalHtml += '<span class="text-muted">无图片</span>';
                    }
                    modalHtml += '</td>';
                    modalHtml += '</tr>';
                });
                
                modalHtml += '</tbody>';
                modalHtml += '</table>';
                modalHtml += '</div>';
                modalHtml += '</div>';
            });
            modalHtml += '</div>';
            
            modalHtml += '</div>';
            modalHtml += '</div>';
        }
        
        // 商家奖品
        if (data.merchant_prizes && data.merchant_prizes.length > 0) {
            modalHtml += '<div class="panel panel-success">';
            modalHtml += '<div class="panel-heading">';
            modalHtml += '<h5 class="panel-title"><i class="fa fa-store"></i> 商家奖品 (' + data.total_merchant_prizes + '个)</h5>';
            modalHtml += '</div>';
            modalHtml += '<div class="panel-body">';
            modalHtml += '<div class="table-responsive">';
            modalHtml += '<table class="table table-striped table-hover">';
            modalHtml += '<thead>';
            modalHtml += '<tr>';
            modalHtml += '<th width="40"><input type="checkbox" id="merchantSelectAll"></th>';
            modalHtml += '<th>奖品名称</th>';
            modalHtml += '<th>原价</th>';
            modalHtml += '<th>活动价</th>';
            modalHtml += '<th>图片</th>';
            modalHtml += '</tr>';
            modalHtml += '</thead>';
            modalHtml += '<tbody>';
            
            data.merchant_prizes.forEach(function(prize) {
                modalHtml += '<tr>';
                modalHtml += '<td><input type="checkbox" class="prize-checkbox" data-prize=\'' + JSON.stringify(prize) + '\'></td>';
                modalHtml += '<td>' + (prize.prize_name || '') + '</td>';
                modalHtml += '<td>¥' + (prize.original_price || 0) + '</td>';
                modalHtml += '<td><strong style="color: #d9534f;">¥' + (prize.activity_price || 0) + '</strong></td>';
                modalHtml += '<td>';
                if (prize.image) {
                    modalHtml += '<img src="' + prize.image + '" style="width: 40px; height: 40px; object-fit: cover;" alt="奖品图片">';
                } else {
                    modalHtml += '<span class="text-muted">无图片</span>';
                }
                modalHtml += '</td>';
                modalHtml += '</tr>';
            });
            
            modalHtml += '</tbody>';
            modalHtml += '</table>';
            modalHtml += '</div>';
            modalHtml += '</div>';
            modalHtml += '</div>';
        }
        
        // 如果没有奖品
        if ((!data.supplier_groups || data.supplier_groups.length === 0) && 
            (!data.merchant_prizes || data.merchant_prizes.length === 0)) {
            modalHtml += '<div class="alert alert-warning">';
            modalHtml += '<i class="fa fa-exclamation-triangle"></i> 没有找到符合条件的奖品';
            if (data.filter_info && (data.filter_info.min_price || data.filter_info.max_price)) {
                modalHtml += '<br><small>当前价格筛选: ';
                if (data.filter_info.min_price) modalHtml += '最低¥' + data.filter_info.min_price;
                if (data.filter_info.min_price && data.filter_info.max_price) modalHtml += ' - ';
                if (data.filter_info.max_price) modalHtml += '最高¥' + data.filter_info.max_price;
                modalHtml += '</small>';
            }
            modalHtml += '</div>';
        }
        
        modalHtml += '</div>'; // 结束左侧区域
        
        // 右侧水果机格子区域
        modalHtml += '<div class="col-md-4">';
        modalHtml += '<div class="panel panel-info">';
        modalHtml += '<div class="panel-heading">';
        modalHtml += '<h4 class="panel-title"><i class="fa fa-th"></i> 奖品排序预览</h4>';
        modalHtml += '</div>';
        modalHtml += '<div class="panel-body">';
        modalHtml += '<div id="slotMachine" style="background: #f8f9fa; border: 2px solid #ddd; border-radius: 8px; padding: 10px;">';
        
        // 生成16个格子的环绕布局 (6行4列，中间留空) - 与设备添加页面完全一致
        
        // 6行4列的布局，中间留空 - 按照设备添加页面的确切布局
        var layout = [
            [1, 2, 3, 4],           // 第1行: 1, 2, 3, 4
            [16, null, null, 5],    // 第2行: 16, 空, 空, 5
            [15, null, null, 6],    // 第3行: 15, 空, 空, 6  
            [14, null, null, 7],    // 第4行: 14, 空, 空, 7
            [13, null, null, 8],    // 第5行: 13, 空, 空, 8
            [12, 11, 10, 9]         // 第6行: 12, 11, 10, 9
        ];
        
        for (var row = 0; row < layout.length; row++) {
            modalHtml += '<div class="slot-row" style="display: flex; margin-bottom: 5px;">';
            
            for (var col = 0; col < layout[row].length; col++) {
                var position = layout[row][col];
                
                if (position === null) {
                    // 中间留空区域 - 完全按照设备添加页面的样式
                    if (row === 1 && (col === 1 || col === 2)) {
                        // 第2行中间：显示"中奖区域"
                        var iconText = col === 1 ? '中奖' : '区域';
                        modalHtml += '<div style="flex: 1; height: 50px; margin-right: 2px; display: flex; align-items: center; justify-content: center; background: transparent;">';
                        modalHtml += '<div style="text-align: center; color: #ccc; font-size: 12px;">';
                        modalHtml += '<i class="fa fa-star"></i><br><small>' + iconText + '</small>';
                        modalHtml += '</div></div>';
                    } else if (row === 2 && (col === 1 || col === 2)) {
                        // 第3行中间：显示箭头
                        var arrow = col === 1 ? 'arrow-right' : 'arrow-left';
                        modalHtml += '<div style="flex: 1; height: 50px; margin-right: 2px; display: flex; align-items: center; justify-content: center; background: transparent;">';
                        modalHtml += '<div style="text-align: center; color: #ccc; font-size: 10px;">';
                        modalHtml += '<i class="fa fa-' + arrow + '"></i>';
                        modalHtml += '</div></div>';
                    } else if (row === 3 && (col === 1 || col === 2)) {
                        // 第4行中间：显示箭头
                        var arrow = col === 1 ? 'arrow-down' : 'arrow-up';
                        modalHtml += '<div style="flex: 1; height: 50px; margin-right: 2px; display: flex; align-items: center; justify-content: center; background: transparent;">';
                        modalHtml += '<div style="text-align: center; color: #ccc; font-size: 10px;">';
                        modalHtml += '<i class="fa fa-' + arrow + '"></i>';
                        modalHtml += '</div></div>';
                    } else if (row === 4 && (col === 1 || col === 2)) {
                        // 第5行中间：显示"中奖区域"
                        var iconText = col === 1 ? '中奖' : '区域';
                        modalHtml += '<div style="flex: 1; height: 50px; margin-right: 2px; display: flex; align-items: center; justify-content: center; background: transparent;">';
                        modalHtml += '<div style="text-align: center; color: #ccc; font-size: 12px;">';
                        modalHtml += '<i class="fa fa-star"></i><br><small>' + iconText + '</small>';
                        modalHtml += '</div></div>';
                    }
                } else {
                    // 实际的奖品格子 - data-position 与显示数字的映射：position → position-1
                    var displayNumber = position - 1; // data-position="1" 显示 "0"
                    modalHtml += '<div class="slot-cell" data-position="' + position + '" style="flex: 1; height: 50px; border: 2px solid #007bff; margin-right: 2px; display: flex; align-items: center; justify-content: center; background: white; cursor: pointer; font-size: 10px; transition: all 0.3s ease;" onmouseover="this.style.backgroundColor=\'#e3f2fd\'" onmouseout="this.style.backgroundColor=\'white\'">';
                    modalHtml += '<div style="text-align: center;">';
                    modalHtml += '<div style="font-weight: bold; color: #007bff;">' + displayNumber + '</div>';
                    modalHtml += '<div class="slot-prize-name" style="font-size: 8px; color: #999;">空位</div>';
                    modalHtml += '</div></div>';
                }
            }
            
            modalHtml += '</div>';
        }
        
        modalHtml += '</div>'; // 结束 slotMachine
        modalHtml += '<div class="text-center" style="margin-top: 10px;">';
        modalHtml += '<small class="text-muted">选中奖品将自动填入格子中</small>';
        modalHtml += '</div>';
        modalHtml += '</div>'; // 结束 panel-body
        modalHtml += '</div>'; // 结束 panel
        modalHtml += '</div>'; // 结束右侧区域
        
        modalHtml += '</div>'; // 结束 row
        
        // 权重设置区域
        modalHtml += '<div id="weightSection" style="margin-top: 20px; display: none;">';
        modalHtml += '<h5><i class="fa fa-cog"></i> 权重设置</h5>';
        modalHtml += '<i class="fa fa-info-circle"></i> 请为选中的奖品设置权重（正数），权重越大被抽中的机会越高；无需填写百分号%';
        modalHtml += '<div id="selectedPrizesList"></div>';
        modalHtml += '</div>';
        
        modalHtml += '</div>';
        modalHtml += '<div class="modal-footer">';
        modalHtml += '<button type="button" class="btn btn-success" id="confirmPrizeSelection">';
        modalHtml += '<i class="fa fa-check"></i> 确认选择';
        modalHtml += '</button>';
        modalHtml += '<button type="button" class="btn btn-default" onclick="DevicePrizeSelector.closeModal()">';
        modalHtml += '<i class="fa fa-times"></i> 取消';
        modalHtml += '</button>';
        modalHtml += '</div>';
        modalHtml += '</div>';
        modalHtml += '</div>';
        modalHtml += '</div>';
        
        // 移除已存在的弹窗
        var existingModal = document.getElementById('prizeModal');
        if (existingModal) {
            existingModal.remove();
        }
        
        // 插入弹窗到页面
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        // 显示弹窗
        var modal = document.getElementById('prizeModal');
        modal.style.display = 'block';
        modal.classList.add('in');
        
        // 添加背景遮罩
        var backdrop = document.createElement('div');
        backdrop.className = 'modal-backdrop fade in';
        backdrop.id = 'prizeModalBackdrop';
        document.body.appendChild(backdrop);
        
        // 初始化弹窗事件
        self.initModalEvents(callback, options);
    },
    
    // 应用价格筛选
    applyPriceFilter: function() {
        var minPrice = document.getElementById('minPriceFilter').value;
        var maxPrice = document.getElementById('maxPriceFilter').value;
        
        // 获取当前的供应商ID和商家ID
        var currentOptions = this.currentOptions || {};
        var newOptions = Object.assign({}, currentOptions);
        
        if (minPrice) {
            newOptions.minPrice = parseFloat(minPrice);
        } else {
            delete newOptions.minPrice;
        }
        
        if (maxPrice) {
            newOptions.maxPrice = parseFloat(maxPrice);
        } else {
            delete newOptions.maxPrice;
        }
        
        // 重新加载奖品列表
        this.showPrizeSelector(this.currentSupplierUserIds, this.currentCallback, newOptions);
    },
    
    // 清除价格筛选
    clearPriceFilter: function() {
        var currentOptions = this.currentOptions || {};
        var newOptions = Object.assign({}, currentOptions);
        delete newOptions.minPrice;
        delete newOptions.maxPrice;
        
        // 重新加载奖品列表
        this.showPrizeSelector(this.currentSupplierUserIds, this.currentCallback, newOptions);
    },
    
    // 初始化弹窗事件
    initModalEvents: function(callback, options, supplierUserIds) {
        var self = this;
        
        // 保存当前参数，用于价格筛选
        self.currentCallback = callback;
        self.currentOptions = options;
        self.currentSupplierUserIds = supplierUserIds;
        
        // 更新概率设置区域
        function updateWeightSection() {
            var weightSection = document.getElementById('weightSection');
            if (!weightSection) return;
            var selectedCheckboxes = document.querySelectorAll('.prize-checkbox:checked');
            var selectedPrizesList = document.getElementById('selectedPrizesList');
            var listHtml = '';
            selectedCheckboxes.forEach(function(checkbox, index) {
                var prizeData = JSON.parse(checkbox.getAttribute('data-prize'));
                listHtml += '<div class="row" style="margin-bottom: 10px;">';
                listHtml += '<div class="col-md-6">';
                listHtml += '<label>' + prizeData.prize_name + '</label>';
                listHtml += '</div>';
                listHtml += '<div class="col-md-4">';
                listHtml += '<div class="input-group">';
                listHtml += '<input type="number" class="form-control weight-input" min="0" step="0.0001" placeholder="权重">';
                listHtml += '</div>';
                listHtml += '</div>';
                listHtml += '<div class="col-md-2">';
                listHtml += '<span class="label label-info">' + (prizeData.supplier_user_text || prizeData.type || '商家') + '</span>';
                listHtml += '</div>';
                listHtml += '</div>';
            });
            if (selectedPrizesList) {
                selectedPrizesList.innerHTML = listHtml;
            }
        }
        
        // 更新水果机格子显示
        function updateSlotMachine() {
            var selectedCheckboxes = document.querySelectorAll('.prize-checkbox:checked');
            var selectedPrizes = [];
            
            selectedCheckboxes.forEach(function(checkbox) {
                try {
                    var prizeData = JSON.parse(checkbox.getAttribute('data-prize'));
                    selectedPrizes.push(prizeData);
                } catch (e) {
                    console.error('解析奖品数据失败:', e);
                }
            });
            
            // 清空所有格子
            var slotCells = document.querySelectorAll('.slot-cell');
            slotCells.forEach(function(cell) {
                var position = cell.getAttribute('data-position');
                cell.innerHTML = '<div style="text-align: center;">' +
                    '<div style="font-weight: bold; color: #666;">' + position + '</div>' +
                    '<div class="slot-prize-name" style="font-size: 10px; color: #999;">空位</div>' +
                    '</div>';
                cell.style.backgroundColor = 'white';
            });
            
            // 按选择顺序填入格子
            selectedPrizes.forEach(function(prize, index) {
                if (index < 24) { // 最多24个格子
                    var targetCell = document.querySelector('.slot-cell[data-position="' + (index + 1) + '"]');
                    if (targetCell) {
                        var prizeName = prize.prize_name || '未知奖品';
                        // 如果奖品名称太长，截取并加省略号
                        if (prizeName.length > 6) {
                            prizeName = prizeName.substring(0, 5) + '...';
                        }
                        
                        targetCell.innerHTML = '<div style="text-align: center;">' +
                            '<div style="font-weight: bold; color: #666;">' + (index + 1) + '</div>' +
                            '<div class="slot-prize-name" style="font-size: 10px; color: #333; font-weight: bold;">' + prizeName + '</div>' +
                            '</div>';
                        targetCell.style.backgroundColor = '#e8f5e8';
                        targetCell.title = '奖品: ' + (prize.prize_name || '未知') + '\nID: ' + prize.id;
                    }
                }
            });
        }
        
        // 绑定供应商全选功能
        var supplierSelectAlls = document.querySelectorAll('.supplier-select-all');
        supplierSelectAlls.forEach(function(selectAll) {
            selectAll.addEventListener('change', function() {
                var supplierId = this.getAttribute('data-supplier');
                var isChecked = this.checked;
                var supplierTab = document.getElementById('supplier-' + supplierId);
                var checkboxes = supplierTab.querySelectorAll('.prize-checkbox');
                
                checkboxes.forEach(function(checkbox) {
                    checkbox.checked = isChecked;
                    var row = checkbox.closest('tr');
                    if (isChecked) {
                        row.classList.add('active');
                    } else {
                        row.classList.remove('active');
                    }
                });
                
                updateWeightSection();
                updateSlotMachine();
            });
        });
        
        // 绑定商家全选功能
        var merchantSelectAll = document.getElementById('merchantSelectAll');
        if (merchantSelectAll) {
            merchantSelectAll.addEventListener('change', function() {
                var isChecked = this.checked;
                var merchantCheckboxes = document.querySelectorAll('#merchantSelectAll').closest('.panel-body').querySelectorAll('.prize-checkbox');
                
                merchantCheckboxes.forEach(function(checkbox) {
                    checkbox.checked = isChecked;
                    var row = checkbox.closest('tr');
                    if (isChecked) {
                        row.classList.add('active');
                    } else {
                        row.classList.remove('active');
                    }
                });
                
                updateWeightSection();
                updateSlotMachine();
            });
        }
        
        // 绑定行点击事件
        var tableRows = document.querySelectorAll('tbody tr');
        tableRows.forEach(function(row) {
            row.addEventListener('click', function() {
                var checkbox = this.querySelector('.prize-checkbox');
                checkbox.checked = !checkbox.checked;
                this.classList.toggle('active', checkbox.checked);
                
                updateWeightSection();
                updateSlotMachine();
            });
        });
        
        // 绑定复选框直接点击事件
        var checkboxes = document.querySelectorAll('.prize-checkbox');
        checkboxes.forEach(function(checkbox) {
            checkbox.addEventListener('click', function(e) {
                e.stopPropagation();
                this.closest('tr').classList.toggle('active', this.checked);
                
                updateWeightSection();
                updateSlotMachine();
            });
        });
        
        // 绑定确认按钮事件
        document.getElementById('confirmPrizeSelection').addEventListener('click', function() {
            var selectedCheckboxes = document.querySelectorAll('.prize-checkbox:checked');
            
            if (selectedCheckboxes.length === 0) {
                alert('请至少选择一个奖品');
                return;
            }
            
            // 检查选中奖品数量是否超过16个（与设备添加页面的16格限制一致）
            if (selectedCheckboxes.length > 16) {
                alert('最多只能选择16个奖品，当前选择了' + selectedCheckboxes.length + '个');
                return;
            }
            
            var selectedPrizes = [];
            var totalWeight = 0;
            var isValid = true;
            
            // 收集权重数据（改为统一读取 .weight-input）
            var weightInputs = document.querySelectorAll('.weight-input');
            var weightMap = {};
            
            weightInputs.forEach(function(input) {
                var prizeId = input.getAttribute('data-prize-id');
                var weight = parseFloat(input.value);
                
                // 验证权重为正数
                if (isNaN(weight) || weight <= 0) {
                    alert('请填写有效的正数权重');
                    isValid = false;
                    return;
                }
                
                if (prizeId) {
                    weightMap[prizeId] = weight;
                }
                totalWeight += weight;
            });
            
            if (!isValid) {
                return;
            }
            
            // 构建选中的奖品数据（字段名仍使用 probability 以兼容后端）
            selectedCheckboxes.forEach(function(checkbox) {
                var prizeData = JSON.parse(checkbox.getAttribute('data-prize'));
                var weight = weightMap[prizeData.id] || 10.0;
                prizeData.probability = weight;
                selectedPrizes.push(prizeData);
            });
            
            // 关闭弹窗
            self.closeModal();
            
            // 执行回调
            if (callback && typeof callback === 'function') {
                callback(selectedPrizes);
            }
        });
    },
    
    // 关闭弹窗
    closeModal: function() {
        var modal = document.getElementById('prizeModal');
        var backdrop = document.getElementById('prizeModalBackdrop');
        
        if (modal) {
            modal.remove();
        }
        if (backdrop) {
            backdrop.remove();
        }
    }
};

// 为了兼容性，将函数添加到全局作用域
window.showPrizeSelector = function(supplierUserIds, callback, options) {
    DevicePrizeSelector.showPrizeSelector(supplierUserIds, callback, options);
};

// 如果有jQuery存在，也注册到Controller中
if (typeof Controller !== 'undefined') {
    Controller.showPrizeSelector = DevicePrizeSelector.showPrizeSelector.bind(DevicePrizeSelector);
}

return DevicePrizeSelector;
});