define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {
// 设备管理 - 奖品选择器 (纯原生JS版本)
var DevicePrizeSelector = {
    // 根据当前页面入口自动选择 API 前缀（/api 或 /api.php）
    _resolveApiUrl: function (url) {
        try {
            // 仅处理以 /api/ 开头的相对路径
            if (typeof url === 'string' && url.indexOf('/api/') === 0) {
                var path = url.substring('/api/'.length); // 移除前缀，保留后续路径
                // 若当前页面是以某个 .php 入口访问（如 gWRGDVqZTd.php），通常需要使用 api.php 入口
                var curPath = (window.location && window.location.pathname) ? window.location.pathname : '';
                var isPhpEntry = /\.php/i.test(curPath);
                var isApiPhp = /api\.php/i.test(curPath);
                // 在 admin 入口（非 api.php）下，优先切换到 /api.php/
                if (isPhpEntry && !isApiPhp) {
                    return '/api.php/' + path;
                }
                // 允许通过全局变量强制指定入口
                if (typeof window !== 'undefined' && window.API_ENTRY_PREFIX) {
                    var pre = String(window.API_ENTRY_PREFIX);
                    if (pre === '/api.php') { return '/api.php/' + path; }
                    if (pre === '/api') { return '/api/' + path; }
                }
                // 默认保留 /api/ 前缀
                return '/api/' + path;
            }
        } catch (e) { /* 忽略错误，返回原值 */ }
        return url;
    },
    // 显示奖品选择器弹窗
    showPrizeSelector: function(supplierUserIds, callback, options) {
        var self = this;
        options = options || {};
        // 调试开关：URL ?all_prices=1 / ?debug_all_prices=1 或 localStorage('prize_debug_all_prices'='1') 跳过等额过滤
        try {
            var qs = (typeof window !== 'undefined' && window.location && window.location.search) ? window.location.search : '';
            var debugAll = /(?:^|[?&])(?:all_prices|debug_all_prices)=1(?:&|$)/.test(qs);
            if (!debugAll && typeof window !== 'undefined' && window.localStorage) {
                debugAll = (localStorage.getItem('prize_debug_all_prices') === '1');
            }
            if (typeof window !== 'undefined') {
                window.__PRIZE_DEBUG_ALL_PRICES__ = !!debugAll;
            }
        } catch(e) {}
        
        // 如果具备分润配置上下文但未传价池金额，先根据设备ID+配置ID查询对应价池金额
        function fetchPoolAmountIfNeeded(opts, done){
            try {
                var needFetch = !!(opts && opts.deviceId && opts.profitConfigId && (opts.lotteryAmount == null || isNaN(parseFloat(opts.lotteryAmount))));
                if (!needFetch) { return done && done(); }
                // 使用后台入口（admin模块）获取设备抽奖金额，避免在 admin 入口下请求 /api.php 造成404
                // 与现有后台JS一致：'device/getLotteryAmounts'
                var url = 'device/getLotteryAmounts?device_id=' + encodeURIComponent(opts.deviceId);
                // 该路径不以 /api/ 开头，_resolveApiUrl 将保持原样（相对路径将命中当前后台入口 .php）
                url = self._resolveApiUrl(url);
                var xhrAmt = new XMLHttpRequest();
                xhrAmt.open('GET', url, true);
                xhrAmt.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                xhrAmt.onreadystatechange = function(){
                    if (xhrAmt.readyState === 4) {
                        try {
                            if (xhrAmt.status === 200) {
                                var resp = JSON.parse(xhrAmt.responseText);
                                // 支持两种返回结构：{code:1,data:{list:[{profit_config_id,lottery_amount}]}} 或 {code:1,data:[...]}
                                var list = null;
                                if (resp && resp.code === 1) {
                                    if (resp.data && Array.isArray(resp.data)) list = resp.data;
                                    else if (resp.data && resp.data.list && Array.isArray(resp.data.list)) list = resp.data.list;
                                }
                                if (Array.isArray(list)) {
                                    var cfgId = String(opts.profitConfigId);
                                    var found = list.find(function(it){
                                        var id = (it.profit_config_id != null ? it.profit_config_id : it.config_id);
                                        return String(id) === cfgId;
                                    });
                                    if (found && found.lottery_amount != null) {
                                        opts.lotteryAmount = parseFloat(found.lottery_amount);
                                    }
                                }
                            } else if (xhrAmt.status === 404) {
                                try { console.warn('[getLotteryAmounts] 入口可能不匹配，后台接口 404：', url); } catch(e) {}
                            }
                        } catch(e) { /* 忽略解析错误 */ }
                        return done && done();
                    }
                };
                xhrAmt.send();
            } catch(e) { return done && done(); }
        }
        
        // 先确保金额上下文正确，再进入后续流程
        return fetchPoolAmountIfNeeded(options, function(){
        // 若未显式传入价池金额，尝试从当前点击的价池卡片中解析
        try {
            if (options.lotteryAmount == null) {
                var ae = document.activeElement;
                var isBtn = ae && ae.classList && ae.classList.contains('select-prize-btn');
                var btn = isBtn ? ae : null;
                if (!btn) {
                    var btns = document.querySelectorAll('.lottery-amount-item .select-prize-btn');
                    if (btns && btns.length === 1) { btn = btns[0]; }
                }
                if (btn && typeof btn.closest === 'function') {
                    var wrap = btn.closest('.lottery-amount-item');
                    var amtInput = wrap ? wrap.querySelector('input[name$="[amount]"]') : null;
                    if (amtInput && amtInput.value) {
                        options.lotteryAmount = parseFloat(amtInput.value);
                    }
                }
            }
        } catch(e) { /* 忽略DOM解析异常 */ }
        // 若未传入价池上下文（profitConfigId + deviceId），给出明确提示，避免用户误以为是“当前价池”
        try {
            var hasPoolContext = options && options.profitConfigId && options.deviceId;
            if (!hasPoolContext) {
                Toastr.warning('未传价池上下文，已使用通用奖品列表');
            }
        } catch(e) { console.log('未传价池上下文，使用通用奖品列表'); }
        
        // 缓存当前调用参数，供筛选与刷新复用
        self.currentSupplierUserIds = supplierUserIds;
        self.currentCallback = callback;
        self.currentOptions = options;
        
        // 获取奖品数据
        // 通用的入口回退请求封装：优先使用解析后的URL，如遇404自动尝试 /index.php/api/ 兼容路径
        function __sendWithEntryFallback(finalUrl, onload){
            var xhr = new XMLHttpRequest();
            xhr.open('GET', finalUrl, true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.onreadystatechange = function(){
                if (xhr.readyState === 4) {
                    if (xhr.status === 404) {
                        // 404时尝试入口回退
                        try { console.warn('[DevicePrizeSelector] 404，尝试入口回退：', finalUrl); } catch(e) {}
                        var altUrl = finalUrl;
                        if (altUrl.indexOf('/api.php/') === 0) {
                            altUrl = '/index.php/api/' + altUrl.substring('/api.php/'.length);
                        } else if (altUrl.indexOf('/api/') === 0) {
                            altUrl = '/index.php' + altUrl;
                        }
                        var xhr2 = new XMLHttpRequest();
                        xhr2.open('GET', altUrl, true);
                        xhr2.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                        xhr2.onreadystatechange = function(){
                            if (xhr2.readyState === 4) {
                                // 将回退结果透传给上层处理
                                onload && onload(xhr2);
                            }
                        };
                        try { xhr2.send(); } catch(e) { onload && onload(xhr); }
                        return;
                    }
                    onload && onload(xhr);
                }
            };
            try { xhr.send(); } catch(e) { onload && onload(xhr); }
        }

        var xhr = null;
        var params = [];
        var url = '';
        // 若传入了分润配置与设备ID，则按分润配置的价池拉取奖品
        var useProfitApi = options && options.profitConfigId && options.deviceId;
        if (useProfitApi) {
            // 使用正确的API接口 api/device/profitprizes
            var urlParams = 'device_id=' + encodeURIComponent(options.deviceId);
            if (options.lotteryAmount != null && !isNaN(parseFloat(options.lotteryAmount))) {
                try { console.log('[api/device/profitprizes] 传入扫码价:', options.lotteryAmount); } catch(e) {}
                var la = parseFloat(options.lotteryAmount);
                urlParams += '&lottery_amount=' + encodeURIComponent(la.toFixed(2));
            }
            // 传递商家与供应商过滤（后端自动兼容逗号或竖线）
            if (options.merchantId) {
                urlParams += '&merchant_id=' + encodeURIComponent(options.merchantId);
            }
            if (supplierUserIds && supplierUserIds.length > 0) {
                try {
                    var supplierIdsStr = supplierUserIds.map(function(x){ return String(x); }).join(',');
                    urlParams += '&supplier_ids=' + encodeURIComponent(supplierIdsStr);
                } catch(e) {}
            }
            url = '/api/device/profitprizes?' + urlParams;
        } else {
            url = '/api/jiangpin/getJiangpinList';
        }
        // 统一解析 API 入口前缀
        url = self._resolveApiUrl(url);
        
        if (!useProfitApi) {
            if (supplierUserIds && supplierUserIds.length > 0) {
                params.push('supplier_user_ids=' + encodeURIComponent(JSON.stringify(supplierUserIds)));
            }
            
            // 添加价格筛选参数（仅通用接口生效）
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
        }
        
        __sendWithEntryFallback(url, function(xhr){
            if (xhr.status === 200) {
                var response = {};
                try { response = JSON.parse(xhr.responseText); } catch(e) { response = {code:0,msg:'返回解析失败'}; }
                if (response.code === 1 && response.data && ((response.data.list && response.data.list.length > 0) || (response.data.merchant_prizes && response.data.merchant_prizes.length > 0) || (response.data.supplier_groups && response.data.supplier_groups.length > 0))) {
                    self.renderPrizeModal(response.data, callback, options, supplierUserIds);
                } else {
                    // 当使用分润接口但设备未绑定该配置或返回数据为空时，自动降级到通用奖品列表
                    if (useProfitApi) {
                        try { Toastr.info('价池不可用或返回为空，已自动降级为通用奖品列表'); } catch (e) { console.log('已降级为通用奖品列表'); }
                        var fallbackUrl = '/api/jiangpin/getJiangpinList';
                        var fallbackParams = [];
                        if (supplierUserIds && supplierUserIds.length > 0) {
                            fallbackParams.push('supplier_user_ids=' + encodeURIComponent(JSON.stringify(supplierUserIds)));
                        }
                        if (options.minPrice) {
                            fallbackParams.push('min_price=' + encodeURIComponent(options.minPrice));
                        }
                        if (options.maxPrice) {
                            fallbackParams.push('max_price=' + encodeURIComponent(options.maxPrice));
                        }
                        if (options.merchantId) {
                            fallbackParams.push('merchant_id=' + encodeURIComponent(options.merchantId));
                        }
                        if (fallbackParams.length > 0) {
                            fallbackUrl += '?' + fallbackParams.join('&');
                        }
                        // 解析兜底入口
                        fallbackUrl = self._resolveApiUrl(fallbackUrl);

                        __sendWithEntryFallback(fallbackUrl, function(fxhr){
                            if (fxhr.status === 200) {
                                var fresp = {};
                                try { fresp = JSON.parse(fxhr.responseText); } catch(e) { fresp = {code:0,msg:'返回解析失败'}; }
                                if (fresp.code === 1 && fresp.data) {
                                    self.renderPrizeModal(fresp.data, callback, options, supplierUserIds);
                                } else {
                                    try { Toastr.error('通用奖品列表加载失败，请稍后重试'); } catch (e) { console.error('通用列表加载失败'); }
                                    alert('获取奖品列表失败: ' + (fresp.msg || response.msg || '未知错误'));
                                }
                            } else {
                                try { Toastr.error('网络错误，通用奖品列表加载失败（' + fxhr.status + '）'); } catch (e) { console.error('网络错误，通用列表加载失败'); }
                                alert('网络请求失败');
                            }
                        });
                    } else {
                        try { Toastr.error('奖品列表加载失败，请稍后重试'); } catch (e) { console.error('奖品列表加载失败'); }
                        alert('获取奖品列表失败: ' + (response.msg || '未知错误'));
                    }
                }
            } else {
                try { Toastr.error('网络错误（' + xhr.status + '），无法加载奖品列表'); } catch (e) { console.error('网络错误，无法加载奖品列表'); }
                alert('网络请求失败');
            }
        });
        });
    },
    
    // 渲染奖品选择弹窗
    renderPrizeModal: function(data, callback, options, supplierUserIds) {
        var self = this;
        options = options || {};
        // 统一获取当前价池金额：优先接口返回，其次由调用方/DOM传入
        var lotteryAmount = null;
        // 优先使用接口返回的金额，但必须是有效的正数
        if (data && data.meta && data.meta.lottery_amount != null) {
            var metaAmt = parseFloat(data.meta.lottery_amount);
            if (!isNaN(metaAmt) && metaAmt > 0) {
                lotteryAmount = metaAmt;
            }
        }
        // 若接口未提供有效金额，则使用调用方传入的金额
        if (lotteryAmount == null && options && options.lotteryAmount != null) {
            var optAmt = parseFloat(options.lotteryAmount);
            if (!isNaN(optAmt) && optAmt > 0) {
                lotteryAmount = optAmt;
            }
        }
        // 兜底：使用窗口最近的点击金额
        if (lotteryAmount == null && typeof window !== 'undefined') {
            if (window.currentLotteryAmount != null && !isNaN(parseFloat(window.currentLotteryAmount))) {
                lotteryAmount = parseFloat(window.currentLotteryAmount);
            } else if (window.lastClickedLotteryAmount != null && !isNaN(parseFloat(window.lastClickedLotteryAmount))) {
                lotteryAmount = parseFloat(window.lastClickedLotteryAmount);
            }
        }
        // 规范为两位小数，避免 39.9 与 39.90 比较误差
        if (lotteryAmount != null && !isNaN(lotteryAmount)) {
            lotteryAmount = __toFixed2(lotteryAmount);
        }
        if (typeof window !== 'undefined') { window.currentLotteryAmount = lotteryAmount; }
        try { console.log('[弹窗] 解析到的扫码价(价池金额):', lotteryAmount); } catch(e) {}

        // 兜底：若仍为空，再从当前点击的价池输入框解析一次
        if (lotteryAmount == null || isNaN(lotteryAmount)) {
            try {
                var ae2 = document.activeElement;
                var isBtn2 = ae2 && ae2.classList && ae2.classList.contains('select-prize-btn');
                var btn2 = isBtn2 ? ae2 : null;
                if (!btn2) {
                    var btns2 = document.querySelectorAll('.lottery-amount-item .select-prize-btn');
                    if (btns2 && btns2.length === 1) { btn2 = btns2[0]; }
                }
                if (btn2 && typeof btn2.closest === 'function') {
                    var wrap2 = btn2.closest('.lottery-amount-item');
                    var amtInput2 = wrap2 ? wrap2.querySelector('input[name$="[amount]"]') : null;
                    if (amtInput2 && amtInput2.value) {
                        var parsed = parseFloat(amtInput2.value);
                        if (!isNaN(parsed)) {
                            lotteryAmount = __toFixed2(parsed);
                            if (typeof window !== 'undefined') { window.currentLotteryAmount = lotteryAmount; }
                        }
                    }
                }
            } catch(e) { /* ignore */ }
            try { console.log('[弹窗] 兜底DOM解析到扫码价:', lotteryAmount); } catch(e) {}
        }
        
        // 创建弹窗HTML
        var modalHtml = '<div class="modal fade" id="prizeModal" tabindex="-1" style="z-index: 999999;">';
        // 放大弹窗并避免覆盖左侧导航（假设左侧导航约240px）
        modalHtml += '<div class="modal-dialog modal-lg" style="width: calc(100vw - 280px); max-width: 1600px; margin-left: 240px;">';
        modalHtml += '<div class="modal-content">';
        modalHtml += '<div class="modal-header" style="position:relative;">';
        modalHtml += '<button type="button" class="close" onclick="DevicePrizeSelector.closeModal()">&times;</button>';
        modalHtml += '<h4 class="modal-title"><i class="fa fa-gift"></i> 选择奖品</h4>';
        // 右上角当前扫码价提示
        var scanPriceText = (lotteryAmount != null && !isNaN(lotteryAmount))
            ? ('<strong style="color:#28a745;">¥' + lotteryAmount.toFixed(2) + '</strong>')
            : '<span class="text-muted">未知</span>';
        modalHtml += '<div id="scanPriceHint" style="position:absolute; right:45px; top:12px; color:#666;">'
            + '<i class="fa fa-qrcode"></i> 当前扫码价：' + scanPriceText + '</div>';
        modalHtml += '</div>';
        // 统一高亮样式与滚动区域
        modalHtml += '<style>\n#prizeModal tbody tr.active{background:#f5fbff;}\n#prizeModal .slot-cell{min-height:60px;}\n#prizeModal .slot-cell .slot-prize-name{font-size:10px;}\n@media (max-width: 1200px){#prizeModal .modal-dialog{margin-left:240px !important;width:calc(100vw - 280px) !important;}}\n</style>';
        modalHtml += '<div class="modal-body" style="max-height: calc(100vh - 220px); overflow-y: auto;">';
        
        // 顶部仅保留全选/取消全选
        modalHtml += '<div class="row" style="margin-bottom: 10px;">';
        modalHtml += '<div class="col-md-12" style="text-align:right;">';
        modalHtml += '<div class="btn-group">';
        modalHtml += '<button type="button" class="btn btn-default" id="btnSelectAll"><i class="fa fa-check-square-o"></i> 全选</button>';
        modalHtml += '<button type="button" class="btn btn-default" id="btnClearAll"><i class="fa fa-square-o"></i> 取消全选</button>';
        modalHtml += '</div>';
        modalHtml += '<span id="selectedCountTip" style="margin-left:10px;color:#888;">已选 0/16</span>';
        // 增加仅显示等额奖品开关
        modalHtml += '<label class="checkbox-inline" style="margin-left:15px;"><input type="checkbox" id="toggleSamePriceOnly"> 仅显示等额奖品</label>';
        modalHtml += '</div>';
        modalHtml += '</div>';
        
        // 奖品列表和水果机格子
        modalHtml += '<div class="row">';
        
        // 左侧奖品列表区域
        modalHtml += '<div class="col-md-8">';
        
        // 统一图片URL处理函数（兼容相对路径与绝对URL）
        function resolveImg(prize) {
            var raw = prize.prize_image || prize.image || prize.pic_url || prize.prizeImage || '';
            if (!raw) return '';
            try {
                // 已是绝对地址直接返回
                if (/^https?:\/\//i.test(raw)) return raw;
                // 使用后端提供的cdnurl前缀
                if (Backend && Backend.api && typeof Backend.api.cdnurl === 'function') {
                    return Backend.api.cdnurl(raw, true);
                }
            } catch (e) {}
            return raw;
        }

        // 统一价格解析与比较，兼容“¥39.90”与“39.9”
        function __toNumber(raw){
            if (raw == null) return NaN;
            if (typeof raw === 'number') return raw;
            var s = String(raw).trim().replace(/[^0-9.\-]/g, '');
            if (!s) return NaN;
            return parseFloat(s);
        }
        function __toFixed2(num){
            var n = __toNumber(num);
            if (isNaN(n)) return NaN;
            return parseFloat(n.toFixed(2));
        }
        function __pricesMatch(a, b){
            var a2 = __toFixed2(a);
            var b2 = __toFixed2(b);
            if (isNaN(a2) || isNaN(b2)) return false;
            return Math.abs(a2 - b2) <= 0.005;
        }

        // 优先显示“供应商/商家”分区；仅当分区数据缺失时回退到统一列表
        var hasSegment = !!(data && (
            (Array.isArray(data.supplier_groups) && data.supplier_groups.length > 0) ||
            (Array.isArray(data.merchant_prizes) && data.merchant_prizes.length > 0)
        ));

        // 若分区数据缺失，则渲染统一列表（含原价/活动价）
        if (!hasSegment && data.list && Array.isArray(data.list) && data.list.length > 0) {
            modalHtml += '<div class="panel panel-info">';
            modalHtml += '<div class="panel-heading">';
            var subtitle = lotteryAmount != null
                ? ' 扫码价¥' + lotteryAmount.toFixed(2) + '：仅允许活动价等于¥' + lotteryAmount.toFixed(2)
                : ' （仅允许活动价与扫码价相等的奖品）';
            modalHtml += '<h5 class="panel-title"><i class="fa fa-coins"></i> 分润配置奖品 (' + data.list.length + '个) ' + subtitle + '</h5>';
            modalHtml += '</div>';
            modalHtml += '<div class="panel-body">';
            modalHtml += '<div class="table-responsive">';
            modalHtml += '<table class="table table-striped table-hover">';
            modalHtml += '<thead><tr><th width="40"></th><th>奖品名称</th><th>原价</th><th>活动价</th><th>库存</th><th>图片</th></tr></thead>';
            modalHtml += '<tbody>';
            data.list.forEach(function(prize){
                var name = prize.prize_name || prize.name || '';
                var orig = (prize.original_price != null ? prize.original_price : 0);
                var act = (prize.activity_price != null ? prize.activity_price : 0);
                var img = resolveImg(prize);
                var stock = (prize.stock_quantity != null ? prize.stock_quantity : (prize.stock != null ? prize.stock : (prize.inventory != null ? prize.inventory : 0)));
                // 体验区规则：仅允许选择“活动价与价池金额等额”的奖品（两位小数比较）
                var sameZone = (lotteryAmount != null) && __pricesMatch(act, lotteryAmount);
                var disabled = (typeof window !== 'undefined' && window.__PRIZE_DEBUG_ALL_PRICES__ === true) ? false : !sameZone; // 调试模式下不禁选
                modalHtml += '<tr>';
                modalHtml += '<td><input type="checkbox" class="prize-checkbox" ' + (disabled ? ('disabled title="活动价需等于扫码价¥' + (lotteryAmount != null ? lotteryAmount.toFixed(2) : '-') + '"') : '') + ' data-prize=\'' + JSON.stringify(prize) + '\'></td>';
                modalHtml += '<td>' + name + '</td>';
                modalHtml += '<td>¥' + orig + '</td>';
                modalHtml += '<td><strong style="color:' + (disabled ? '#999' : '#d9534f') + ';">¥' + act + '</strong>' + (disabled ? ' <span class="label label-default" style="margin-left:6px;">不符扫码价</span>' : ' <span class="label label-success" style="margin-left:6px;">符合扫码价</span>') + '</td>';
                modalHtml += '<td>' + stock + '</td>';
                modalHtml += '<td>' + (img ? ('<img src="' + img + '" style="width:40px;height:40px;object-fit:cover;" alt="奖品图片" onerror="this.style.display=\'none\'">') : '<span class="text-muted">无图片</span>') + '</td>';
                modalHtml += '</tr>';
            });
            modalHtml += '</tbody></table></div></div></div>';
        }
        
        // 根据存在情况准备面板HTML，并在同时存在时并排显示
        var hasMerchant = (data.merchant_prizes && data.merchant_prizes.length > 0);
        var hasSupplier = (data.supplier_groups && data.supplier_groups.length > 0);
        var merchantSection = '';
        var supplierSection = '';

        // 商家面板（内容生成到 merchantSection）
        if (hasMerchant) {
            merchantSection += '<div class="panel panel-primary">';
            merchantSection += '<div class="panel-heading">';
            var sub3 = lotteryAmount != null
                ? '（扫码价¥' + lotteryAmount.toFixed(2) + '：仅允许活动价等于¥' + lotteryAmount.toFixed(2) + '）'
                : '（仅允许活动价与扫码价相等的奖品）';
            merchantSection += '<h5 class="panel-title"><i class="fa fa-store"></i> 商家奖品 (' + ((typeof data.total_merchant_prizes === 'number') ? data.total_merchant_prizes : (Array.isArray(data.merchant_prizes) ? data.merchant_prizes.length : 0)) + '个)' + sub3 + '</h5>';
            merchantSection += '</div>';
            merchantSection += '<div class="panel-body">';
            merchantSection += '<div class="table-responsive">';
            merchantSection += '<table class="table table-striped table-hover">';
            merchantSection += '<thead>';
            merchantSection += '<tr>';
            merchantSection += '<th width="40"></th>';
            merchantSection += '<th>奖品名称</th>';
            merchantSection += '<th>原价</th>';
            merchantSection += '<th>活动价</th>';
            merchantSection += '<th>库存</th>';
            merchantSection += '<th>图片</th>';
            merchantSection += '</tr>';
            merchantSection += '</thead>';
            merchantSection += '<tbody>';
            
            data.merchant_prizes.forEach(function(prize) {
                var act = (prize.activity_price != null ? prize.activity_price : 0);
                var sameZone = (lotteryAmount != null) && __pricesMatch(act, lotteryAmount);
                var disabled = (typeof window !== 'undefined' && window.__PRIZE_DEBUG_ALL_PRICES__ === true) ? false : !sameZone;
                try { console.log('[商家列表] 价格匹配检查:', { act: act, lotteryAmount: lotteryAmount, sameZone: sameZone }); } catch(e) {}
                merchantSection += '<tr>';
                merchantSection += '<td><input type="checkbox" class="prize-checkbox" ' + (disabled ? ('disabled title="活动价需等于扫码价¥' + (lotteryAmount != null ? lotteryAmount.toFixed(2) : '-') + '"') : '') + ' data-prize=\'' + JSON.stringify(prize) + '\'></td>';
                merchantSection += '<td>' + ((prize.prize_name || prize.name || prize.product_name || prize.goods_name || prize.title || "")) + '</td>';
                merchantSection += '<td>¥' + (prize.original_price || 0) + '</td>';
                merchantSection += '<td><strong style="color:' + (disabled ? '#999' : '#d9534f') + ';">¥' + (prize.activity_price || 0) + '</strong>' + (disabled ? ' <span class="label label-default" style="margin-left:6px;">不符扫码价</span>' : ' <span class="label label-success" style="margin-left:6px;">符合扫码价</span>') + '</td>';
                var stock = (prize.stock_quantity != null ? prize.stock_quantity : (prize.stock != null ? prize.stock : (prize.inventory != null ? prize.inventory : 0)));
                merchantSection += '<td>' + stock + '</td>';
                merchantSection += '<td>';
                var img3 = resolveImg(prize);
                if (img3) {
                    merchantSection += '<img src="' + img3 + '" style="width: 40px; height: 40px; object-fit: cover;" alt="奖品图片" onerror="this.style.display=\'none\'">';
                } else {
                    merchantSection += '<span class="text-muted">无图片</span>';
                }
                merchantSection += '</td>';
                merchantSection += '</tr>';
            });
            
            merchantSection += '</tbody>';
            merchantSection += '</table>';
            merchantSection += '</div>';
            merchantSection += '</div>';
            merchantSection += '</div>';
        }
        
        // 供应商面板（内容生成到 supplierSection）
        if (hasSupplier) {
            supplierSection += '<div class="panel panel-primary">';
            supplierSection += '<div class="panel-heading">';
            var sub2 = lotteryAmount != null
                ? ' 扫码价¥' + lotteryAmount.toFixed(2) + '：仅允许活动价等于¥' + lotteryAmount.toFixed(2)
                : ' （仅允许活动价与扫码价相等的奖品）';
            supplierSection += '<h5 class="panel-title"><i class="fa fa-industry"></i> 供应商奖品 (' + ((typeof data.total_supplier_prizes === 'number') ? data.total_supplier_prizes : ((Array.isArray(data.supplier_groups) ? data.supplier_groups.reduce(function(sum, g){ return sum + (Array.isArray(g.prizes) ? g.prizes.length : 0); }, 0) : 0))) + '个) ' + sub2 + '</h5>';
            supplierSection += '</div>';
            supplierSection += '<div class="panel-body">';
            
            // 供应商标签页（保留，但移除各自的全选）
            supplierSection += '<ul class="nav nav-tabs" role="tablist">';
            data.supplier_groups.forEach(function(group, index) {
                var activeClass = index === 0 ? 'active' : '';
                supplierSection += '<li role="presentation" class="' + activeClass + '">';
                supplierSection += '<a href="#supplier-' + ((group.supplier_id != null) ? group.supplier_id : ('g' + index)) + '" role="tab" data-toggle="tab">';
                supplierSection += (((group.supplier_name && !/^(undefined|null)$/i.test(String(group.supplier_name).trim())) ? group.supplier_name : '未分组')) + ' (' + ((typeof group.total === 'number') ? group.total : (Array.isArray(group.prizes) ? group.prizes.length : 0)) + ')';
                supplierSection += '</a>'; 
                supplierSection += '</li>';
            });
            supplierSection += '</ul>';
            
            // 供应商奖品内容
            supplierSection += '<div class="tab-content" style="margin-top: 10px;">';
            data.supplier_groups.forEach(function(group, index) {
                var activeClass = index === 0 ? 'active' : '';
                supplierSection += '<div role="tabpanel" class="tab-pane ' + activeClass + '" id="supplier-' + ((group.supplier_id != null) ? group.supplier_id : ('g' + index)) + '">';
                supplierSection += '<div class="table-responsive">';
                supplierSection += '<table class="table table-striped table-hover">';
                supplierSection += '<thead>';
                supplierSection += '<tr>';
                supplierSection += '<th width="40"></th>';
                supplierSection += '<th>奖品名称</th>';
                supplierSection += '<th>原价</th>';
                supplierSection += '<th>活动价</th>';
                supplierSection += '<th>库存</th>';
                supplierSection += '<th>图片</th>';
                supplierSection += '</tr>';
                supplierSection += '</thead>';
                supplierSection += '<tbody>';
                
                group.prizes.forEach(function(prize) {
                    var act = (prize.activity_price != null ? prize.activity_price : 0);
                    var sameZone = (lotteryAmount != null) && __pricesMatch(act, lotteryAmount);
                    var disabled = (typeof window !== 'undefined' && window.__PRIZE_DEBUG_ALL_PRICES__ === true) ? false : !sameZone;
                    try { console.log('[供应商分组] 价格匹配检查:', { act: act, lotteryAmount: lotteryAmount, sameZone: sameZone }); } catch(e) {}
                    supplierSection += '<tr>';
                    supplierSection += '<td><input type="checkbox" class="prize-checkbox" ' + (disabled ? ('disabled title="活动价需等于扫码价¥' + (lotteryAmount != null ? lotteryAmount.toFixed(2) : '-') + '"') : '') + ' data-prize=\'' + JSON.stringify(prize) + '\'></td>';
                    supplierSection += '<td>' + ((prize.prize_name || prize.name || prize.product_name || prize.goods_name || prize.title || "")) + '</td>';
                    supplierSection += '<td>¥' + (prize.original_price || 0) + '</td>';
                    supplierSection += '<td><strong style="color:' + (disabled ? '#999' : '#d9534f') + ';">¥' + (prize.activity_price || 0) + '</strong>' + (disabled ? ' <span class="label label-default" style="margin-left:6px;">不符扫码价</span>' : ' <span class="label label-success" style="margin-left:6px;">符合扫码价</span>') + '</td>';
                    var stock = (prize.stock_quantity != null ? prize.stock_quantity : (prize.stock != null ? prize.stock : (prize.inventory != null ? prize.inventory : 0)));
                    supplierSection += '<td>' + stock + '</td>';
                    supplierSection += '<td>';
                    var img2 = resolveImg(prize);
                    if (img2) {
                        supplierSection += '<img src="' + img2 + '" style="width: 40px; height: 40px; object-fit: cover;" alt="奖品图片" onerror="this.style.display=\'none\'">';
                    } else {
                        supplierSection += '<span class="text-muted">无图片</span>';
                    }
                    supplierSection += '</td>';
                    supplierSection += '</tr>';
                });
                
                supplierSection += '</tbody>';
                supplierSection += '</table>';
                supplierSection += '</div>';
                supplierSection += '</div>';
            });
            supplierSection += '</div>';
            
            supplierSection += '</div>';
            supplierSection += '</div>';
        }

        // 输出：同时存在时并排，否则按照“商家在上、供应商在下”顺序堆叠
        if (hasMerchant && hasSupplier) {
            modalHtml += '<div class="row">';
            modalHtml += '<div class="col-md-6">' + merchantSection + '</div>';
            modalHtml += '<div class="col-md-6">' + supplierSection + '</div>';
            modalHtml += '</div>';
        } else {
            // 单列显示时，商家优先
            modalHtml += merchantSection;
            modalHtml += supplierSection;
        }
        
        // 如果没有任何奖品（分区与统一列表都为空）
        var listEmpty = !(data.list && Array.isArray(data.list) && data.list.length > 0);
        if (listEmpty && (!data.supplier_groups || data.supplier_groups.length === 0) && 
            (!data.merchant_prizes || data.merchant_prizes.length === 0)) {
            modalHtml += '<div class="alert alert-warning">';
            modalHtml += '<i class="fa fa-exclamation-triangle"></i> 此扫码价暂无可选奖品';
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
                    modalHtml += '<div class="slot-prize-name" style="font-size: 8px; color: #999;"></div>';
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
        
        // 移除权重设置区域（按系统“概率”字段为准，不在此填写）
        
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
        
        // 移除权重输入逻辑，沿用系统内置概率字段
        
        // 根据缓存预选中已保存的奖品（高亮行 + 勾选）
        function preselectFromCache() {
            try {
                var cfgId = null;
                if (options && options.profitConfigId) {
                    cfgId = options.profitConfigId;
                } else if (typeof window !== 'undefined' && window.currentConfigId) {
                    cfgId = window.currentConfigId;
                } else if (typeof window !== 'undefined' && window.currentProfitConfigId) {
                    cfgId = window.currentProfitConfigId;
                }

                var cached = (typeof window !== 'undefined' && window.configPrizes && cfgId && Array.isArray(window.configPrizes[cfgId]))
                    ? window.configPrizes[cfgId]
                    : null;

                if (!cached || cached.length === 0) { return; }

                var cachedIds = cached.map(function(p){ return parseInt(p.id, 10); }).filter(function(x){ return !isNaN(x); });
                var checkboxes = document.querySelectorAll('.prize-checkbox');
                checkboxes.forEach(function(cb){
                    try {
                        var pdata = JSON.parse(cb.getAttribute('data-prize')) || {};
                        var pid = parseInt(pdata.id, 10);
                        if (!isNaN(pid) && cachedIds.indexOf(pid) !== -1) {
                            cb.checked = true;
                            var row = cb.closest('tr');
                            if (row) { row.classList.add('active'); }
                        }
                    } catch(e) {}
                });
            } catch (e) {
                console.warn('预选中已保存奖品失败:', e);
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
                var displayNumber = (parseInt(position, 10) - 1);
                cell.innerHTML = '<div style="text-align: center;">' +
                    '<div style="font-weight: bold; color: #666;">' + displayNumber + '</div>' +
                    '<div class="slot-prize-name" style="font-size: 10px; color: #999;"></div>' +
                    '</div>';
                cell.style.backgroundColor = 'white';
            });
            
            // 按选择顺序填入格子（最多16个，与布局一致）
            selectedPrizes.forEach(function(prize, index) {
                if (index < 16) {
                    var position = index + 1; // 数据位置从1到16
                    var targetCell = document.querySelector('.slot-cell[data-position="' + position + '"]');
                    if (targetCell) {
                        var prizeName = prize.prize_name || prize.name || prize.product_name || prize.goods_name || prize.title || '未知奖品';
                        if (prizeName.length > 6) {
                            prizeName = prizeName.substring(0, 5) + '...';
                        }
                        var displayNumber = position - 1; // 与初始渲染保持一致（显示0-15）
                        // 网格仅显示序号与名称，价格/库存不在16宫格中展示
                        targetCell.innerHTML = '<div style="text-align: center;">' +
                            '<div style="font-weight: bold; color: #666;">' + displayNumber + '</div>' +
                            '<div class="slot-prize-name" style="font-size: 10px; color: #333; font-weight: bold;">' + prizeName + '</div>' +
                            '</div>';
                        targetCell.style.backgroundColor = '#e8f5e8';
                        targetCell.title = '奖品: ' + (prize.prize_name || prize.name || prize.product_name || prize.goods_name || prize.title || '未知') + '\nID: ' + (prize.id != null ? prize.id : '-') ;
                    }
                }
            });
        }
        
        // 绑定全局“全选/取消全选”按钮
        var btnSelectAll = document.getElementById('btnSelectAll');
        var btnClearAll = document.getElementById('btnClearAll');
        if (btnSelectAll) {
            btnSelectAll.addEventListener('click', function() {
                // 仅在当前可见的列表/标签页中执行全选
                var allCheckboxes = Array.prototype.slice.call(document.querySelectorAll('#prizeModal .prize-checkbox')).filter(function(cb){
                    return cb.offsetParent !== null && !cb.disabled; // 仅可见且可选中
                });
                var alreadySelected = document.querySelectorAll('.prize-checkbox:checked').length;
                var canSelect = 16 - alreadySelected;
                if (canSelect <= 0) {
                    alert('最多选择16个奖品，已达到上限');
                    return;
                }
                var selectedThisClick = 0;
                for (var i = 0; i < allCheckboxes.length; i++) {
                    var checkbox = allCheckboxes[i];
                    if (!checkbox.checked) {
                        checkbox.checked = true;
                        var row = checkbox.closest('tr');
                        if (row) row.classList.add('active');
                        try { checkbox.dispatchEvent(new Event('change', { bubbles: true })); } catch(e) {}
                        selectedThisClick++;
                        if (selectedThisClick >= canSelect) break;
                    }
                }
                if (selectedThisClick < allCheckboxes.length && (alreadySelected + selectedThisClick) === 16) {
                    alert('已为您选择到16个，无法继续全选更多');
                }
                setTimeout(function(){
                    updateSlotMachine();
                    updateSelectedCountTip();
                }, 0);
            });
        }
        if (btnClearAll) {
            btnClearAll.addEventListener('click', function() {
                // 仅清除当前可见的列表/标签页中的选择
                var allCheckboxes = Array.prototype.slice.call(document.querySelectorAll('#prizeModal .prize-checkbox')).filter(function(cb){
                    return cb.offsetParent !== null; // 仅可见
                });
                allCheckboxes.forEach(function(checkbox) {
                    checkbox.checked = false;
                    var row = checkbox.closest('tr');
                    if (row) row.classList.remove('active');
                    try {
                        var evt = new Event('change', { bubbles: true });
                        checkbox.dispatchEvent(evt);
                    } catch (e) {}
                });
                setTimeout(function(){
                    // 移除无效的 updateWeightSection 调用，避免报错中断后续逻辑
                    updateSlotMachine();
                    updateSelectedCountTip();
                }, 0);
            });
        }
        
        // 绑定行点击事件
        var tableRows = document.querySelectorAll('tbody tr');
        tableRows.forEach(function(row) {
            row.addEventListener('click', function() {
                var checkbox = this.querySelector('.prize-checkbox');
                if (checkbox && checkbox.disabled) { return; }
                var willCheck = !checkbox.checked;
                if (willCheck) {
                    var currentCount = document.querySelectorAll('.prize-checkbox:checked').length;
                    if (currentCount >= 16) {
                        alert('最多只能选择16个奖品，请取消一些后再选');
                        return;
                    }
                }
                checkbox.checked = willCheck;
                this.classList.toggle('active', checkbox.checked);
                updateSlotMachine();
                updateSelectedCountTip();
            });
        });
        
        // 绑定复选框直接点击事件
        var checkboxes = document.querySelectorAll('.prize-checkbox');
        checkboxes.forEach(function(checkbox) {
            checkbox.addEventListener('click', function(e) {
                e.stopPropagation();
                if (this.disabled) { return; }
                if (this.checked) {
                    var currentCount = document.querySelectorAll('.prize-checkbox:checked').length;
                    if (currentCount > 16) {
                        // 超出时立即撤销勾选并提示
                        this.checked = false;
                        alert('最多选择16个奖品，第17个会被拦截');
                        return;
                    }
                } else {
                    // 取消勾选直接通过
                }
                this.closest('tr').classList.toggle('active', this.checked);
                updateSlotMachine();
                updateSelectedCountTip();
            });
        });

        // 仅显示等额奖品过滤
        function filterRowsBySamePrice() {
            // 价格解析与等额比较助手，避免 __pricesMatch 未定义
            var __normalizePrice = function (val) {
                if (val == null) return 0;
                if (typeof val === 'number') return val;
                if (typeof val === 'string') {
                    var s = val.replace(/[^0-9.\-]/g, '');
                    var n = parseFloat(s);
                    return isNaN(n) ? 0 : n;
                }
                // 兼容对象形式 {amount: xxx}
                try { if (val.amount != null) return parseFloat(val.amount) || 0; } catch(e) {}
                return 0;
            };
            var __pricesMatch = function (a, b) {
                var pa = __normalizePrice(a);
                var pb = __normalizePrice(b);
                // 容差 0.01，避免浮点误差
                return Math.abs(pa - pb) <= 0.01;
            };

            var toggle = document.getElementById('toggleSamePriceOnly');
            if (!toggle) return;
            var onlySame = ((typeof window !== 'undefined' && window.__PRIZE_DEBUG_ALL_PRICES__ === true) ? false : toggle.checked);
            var rows = Array.prototype.slice.call(document.querySelectorAll('#prizeModal tbody tr'));
            var currentAmt = (typeof window !== 'undefined' && window.currentLotteryAmount != null) ? window.currentLotteryAmount : lotteryAmount;
            rows.forEach(function(row){
                var cb = row.querySelector('.prize-checkbox');
                if (!cb) return;
                var pdata = {};
                try { pdata = JSON.parse(cb.getAttribute('data-prize')) || {}; } catch(e) {}
                var act = (pdata.activity_price != null ? pdata.activity_price : 0);
                var match = (currentAmt != null) && __pricesMatch(act, currentAmt);
                var isDisabled = !!cb.disabled;
                // 开启“仅显示等额奖品”时，顺便隐藏被禁用（不等额）的行
                row.style.display = (onlySame && (!match || isDisabled)) ? 'none' : '';
            });
        }
        var toggleEl = document.getElementById('toggleSamePriceOnly');
        if (toggleEl) {
            toggleEl.addEventListener('change', function(){
                filterRowsBySamePrice();
                updateSelectedCountTip();
            });
            // 初始化一次过滤状态
            filterRowsBySamePrice();
        }

        // 标签页切换后自动重新应用“仅显示等额奖品”过滤，确保开关在任何切换后都生效
        try {
            var tabLinks = Array.prototype.slice.call(document.querySelectorAll('#prizeModal .nav-tabs a'));
            tabLinks.forEach(function(link){
                // 兼容无jQuery环境：点击时在UI切换后执行过滤
                link.addEventListener('click', function(){
                    setTimeout(function(){
                        filterRowsBySamePrice();
                        updateSelectedCountTip();
                    }, 0);
                });
            });
            // 若存在jQuery与Bootstrap事件，则在真正显示完成后执行一次
            if (typeof $ !== 'undefined') {
                $('#prizeModal .nav-tabs a').on('shown.bs.tab', function(){
                    filterRowsBySamePrice();
                    updateSelectedCountTip();
                });
            }
        } catch (e) { console.warn('绑定标签页切换过滤失败:', e); }
        
        // 绑定确认按钮事件（校验数量上限；不再要求“权重”填写）
        var confirmBtnEl = document.getElementById('confirmPrizeSelection');
        if (confirmBtnEl) {
        confirmBtnEl.addEventListener('click', function() {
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
            // 交互反馈：立即提示正在提交，避免“没有反应”的感受
            try {
                var msgInfo = '正在提交所选奖品，共 ' + selectedCheckboxes.length + ' 个...';
                if (typeof Toastr !== 'undefined') { Toastr.info(msgInfo); } else { console.log(msgInfo); }
            } catch(e) {}
            selectedCheckboxes.forEach(function(checkbox) {
                try {
                    var prizeData = JSON.parse(checkbox.getAttribute('data-prize')) || {};
                    // 不改动系统已有概率字段，如 probability/stock_probability 等
                    selectedPrizes.push(prizeData);
                } catch(e) {}
            });
            
            // 若具备分润配置ID，则在确认时直接持久化保存，避免“只缓存不落库”造成回显失败
            try {
                var cfgId = (options && options.profitConfigId) ? options.profitConfigId
                    : (typeof window !== 'undefined' && (window.currentConfigId || window.currentProfitConfigId) ? (window.currentConfigId || window.currentProfitConfigId) : null);
                if (cfgId) {
                    // 将奖品按类型拆分（优先使用显式type，其次根据merchant相关字段推断）
                    var getType = function(p){
                        if (p && (p.type === 'supplier' || p.type === 'merchant')) return p.type;
                        // 推断：存在 merchant 字段归类为商家，否则归类为供应商
                        if (p && (p.merchant_user_id != null || p.merchant_id != null || p.owner_type === 'merchant')) return 'merchant';
                        return 'supplier';
                    };
                    var supplierArr = selectedPrizes.filter(function(p){ return getType(p) === 'supplier'; });
                    var merchantArr = selectedPrizes.filter(function(p){ return getType(p) === 'merchant'; });

                    var ajaxSave = function(type, arr){
                        return new Promise(function(resolve, reject){
                            if (!arr || arr.length === 0) return resolve({skip:true});
                            if (typeof Fast !== 'undefined' && Fast.api && Fast.api.ajax) {
                                Fast.api.ajax({
                                    url: Fast.api.fixurl('device/savePrizes'),
                                    type: 'POST',
                                    data: { profit_config_id: cfgId, prize_type: type, prizes: JSON.stringify(arr) }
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
                                }, function(err){ console && console.warn && console.warn('保存奖品失败(Fast.api.ajax selector):', err); 
                                    var msg = '保存奖品失败';
                                    try {
                                        if (err && err.msg) { msg = err.msg; }
                                        var removed = (err && err.data && err.data.removed_invalid_ids) ? err.data.removed_invalid_ids : [];
                                        if (removed && removed.length > 0) { msg += '；已移除无效/已删除的奖品ID：' + removed.join(','); }
                                    } catch(e) {}
                                    try { Toastr.error(msg); } catch(e) { alert(msg); }
                                    reject(err); });
                            } else if (typeof $ !== 'undefined' && $.ajax) {
                                $.ajax({
                                    url: (typeof Fast !== 'undefined' && Fast.api && Fast.api.fixurl) ? Fast.api.fixurl('device/savePrizes') : 'device/savePrizes',
                                    method: 'POST',
                                    data: { profit_config_id: cfgId, prize_type: type, prizes: JSON.stringify(arr) },
                                    success: function(resp){
                                        try {
                                            var infoMsgParts = [];
                                            var removed = (resp && resp.data && resp.data.removed_invalid_ids) ? resp.data.removed_invalid_ids : [];
                                            if (resp && resp.msg) { infoMsgParts.push(String(resp.msg)); }
                                            if (removed && removed.length > 0) { infoMsgParts.push('已移除无效/已删除的奖品ID：' + removed.join(',')); }
                                            if (infoMsgParts.length) {
                                                try { Toastr.info(infoMsgParts.join('；')); } catch(e) { console.log(infoMsgParts.join('；')); }
                                            }
                                        } catch(e) {}
                                        resolve(resp);
                                    },
                                    error: function(xhr){ 
                                        console && console.warn && console.warn('保存奖品失败($.ajax selector):', xhr && xhr.responseText);
                                        var msg = '保存失败';
                                        try {
                                            var resp = (xhr && xhr.responseJSON) ? xhr.responseJSON : {};
                                            if (resp && resp.msg) { msg = resp.msg; }
                                            var removed = (resp && resp.data && resp.data.removed_invalid_ids) ? resp.data.removed_invalid_ids : [];
                                            if (removed && removed.length > 0) { msg += '；已移除无效/已删除的奖品ID：' + removed.join(','); }
                                        } catch(e) {}
                                        try { Toastr.error(msg); } catch(e) { alert(msg); }
                                        reject({msg: msg, detail: xhr && xhr.responseText}); 
                                    }
                                });
                            } else {
                                // 环境不支持Ajax时直接跳过（仍写入缓存）
                                resolve({skip:true});
                            }
                        });
                    };

                    ajaxSave('supplier', supplierArr)
                        .then(function(){ return ajaxSave('merchant', merchantArr); })
                        .then(function(){
                            try { if (typeof Toastr !== 'undefined') { Toastr.success('奖品已保存到分润配置'); } } catch(e) {}
                            // 更新本地缓存用于回显
                            if (typeof window !== 'undefined') {
                                window.configPrizes = window.configPrizes || {};
                                window.configPrizes[cfgId] = selectedPrizes.slice();
                            }
                            // 保存成功后立即刷新右侧预览，确保回显
                            try {
                                if (typeof updatePrizePreviewForConfig === 'function') {
                                    var originalConfigId = (typeof window !== 'undefined') ? window.currentProfitConfigId : null;
                                    if (typeof window !== 'undefined') { window.currentProfitConfigId = String(cfgId); }
                                    updatePrizePreviewForConfig();
                                    if (typeof window !== 'undefined') { window.currentProfitConfigId = originalConfigId; }
                                }
                            } catch (e) { console && console.warn && console.warn('刷新预览失败:', e); }
                        })
                        .catch(function(err){
                            var baseMsg = '保存奖品失败，请稍后重试';
                            var detail = null;
                            try {
                                detail = (err && (err.detail || err.message || err.msg || (err.responseJSON && err.responseJSON.message) || err.responseText)) || null;
                            } catch(e) {}
                            var msg = detail ? (baseMsg + '：' + String(detail).slice(0, 200)) : baseMsg;
                            try { if (typeof Toastr !== 'undefined') { Toastr.error(msg); } else { alert(msg); } } catch(e) { alert(msg); }
                        });
                }
            } catch (e) {
                console.warn('确认选择时保存分润配置奖品异常:', e);
            }

            // 根据选项决定是否自动关闭弹窗（默认关闭）
            try {
                var shouldClose = true;
                if (options && options.autoCloseOnConfirm === false) {
                    shouldClose = false;
                }
                if (shouldClose) {
                    self.closeModal();
                }
            } catch(e) { self.closeModal(); }
            
            // 执行回调
            if (callback && typeof callback === 'function') {
                callback(selectedPrizes);
            }
        });
        } else {
            console.warn('未找到确认按钮#confirmPrizeSelection，事件未绑定');
            // 兜底：使用事件委托捕获点击
            try {
                document.addEventListener('click', function(ev){
                    var t = ev.target || ev.srcElement;
                    if (t && t.id === 'confirmPrizeSelection') {
                        ev.preventDefault();
                        // 若首次进入此分支，重新初始化事件（避免重复绑定）
                        var el = document.getElementById('confirmPrizeSelection');
                        if (el) {
                            el.click();
                        }
                    }
                }, true);
            } catch(e) {}
        }

        // 已选数量提示
        function updateSelectedCountTip() {
            var tip = document.getElementById('selectedCountTip');
            if (!tip) return;
            var count = document.querySelectorAll('.prize-checkbox:checked').length;
            tip.textContent = '已选 ' + count + '/16';
            tip.style.color = count >= 16 ? '#d9534f' : '#888';
        }
        // 预选中 + 刷新一次（高亮与右侧预览即时回显）
        preselectFromCache();
        updateSlotMachine();
        updateSelectedCountTip();

        // 允许点击遮罩或按 ESC 关闭弹窗
        try {
            var backdropEl = document.getElementById('prizeModalBackdrop');
            if (backdropEl) {
                backdropEl.addEventListener('click', function () { self.closeModal(); });
            }
            var escHandler = function (e) { if (e.key === 'Escape') { self.closeModal(); } };
            document.addEventListener('keydown', escHandler, { once: true });
        } catch (e) {}
    },
    
    // 关闭弹窗
    closeModal: function() {
        var modal = document.getElementById('prizeModal');
        var backdrop = document.getElementById('prizeModalBackdrop');
        var staticBackdrop = document.getElementById('modal-backdrop');

        if (modal) {
            modal.remove();
        }
        if (backdrop) {
            backdrop.remove();
        }
        if (staticBackdrop) {
            staticBackdrop.remove();
        }

        // 兜底：移除所有残留的 bootstrap 遮罩
        try {
            var strayBackdrops = document.querySelectorAll('.modal-backdrop');
            strayBackdrops.forEach(function (bd) { bd.parentNode && bd.parentNode.removeChild(bd); });
        } catch (e) {}

        // 恢复页面滚动
        try { document.body.classList.remove('modal-open'); } catch(e) {}
        try { document.body.style.removeProperty('padding-right'); } catch(e) {}
    }
};

// 为了兼容性，将函数添加到全局作用域
window.DevicePrizeSelector = DevicePrizeSelector;
window.showPrizeSelector = function(supplierUserIds, callback, options) {
    DevicePrizeSelector.showPrizeSelector(supplierUserIds, callback, options);
};

// 如果有jQuery存在，也注册到Controller中
if (typeof Controller !== 'undefined') {
    Controller.showPrizeSelector = DevicePrizeSelector.showPrizeSelector.bind(DevicePrizeSelector);
}

return DevicePrizeSelector;
});