define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {
    // 调试助手：开启开关并提供统一日志入口
    window.__REF_DEBUG__ = true;
    function __ref_dbg(){ try{ if(window.__REF_DEBUG__ && window.console){ console.log.apply(console, ['[Referral]'].concat([].slice.call(arguments))); } }catch(e){} }

    var Controller = {
        index: function () {
            // 初始化表格
            var table = $("#table");

            // 统一：对齐订单页初始化
            Table.api.init({
                extend: {
                    index_url: 'referral/index' + location.search,
                    add_url: 'referral/add',
                    edit_url: 'referral/edit',
                    del_url: 'referral/del',
                    multi_url: 'referral/multi',
                    import_url: 'referral/import',
                    table: 'referral'
                }
            });

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID'},
                        {field: 'referrer_username', title: '推荐人用户名', operate: 'LIKE'},
                        {field: 'referrer_nickname', title: '推荐人昵称', operate: 'LIKE'},
                        {field: 'referee_username', title: '被推荐人用户名', operate: 'LIKE'},
                        {field: 'referee_nickname', title: '被推荐人昵称', operate: 'LIKE'},
                        {field: 'referral_code', title: '推荐码', operate: 'LIKE'},
                        {field: 'device_id', title: '设备ID', operate: 'LIKE'},
                        {field: 'status', title: '状态', searchList: {"1":"正常","0":"隐藏"}, formatter: Table.api.formatter.status},
                        {field: 'createtime', title: '创建时间', operate:'RANGE', addclass:'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: '操作', table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
            try { __ref_dbg('index table bound', $.fn.bootstrapTable.defaults.extend.index_url); } catch(e) {}

            // 追加：监听表格数据加载成功/失败，抓取XHR数据形态
            try {
                table.on('load-success.bs.table', function (e, data) {
                    try {
                        var total = (data && typeof data.total !== 'undefined') ? data.total : undefined;
                        var rowsLen = (data && data.rows && data.rows.length) ? data.rows.length : 0;
                        __ref_dbg('table load success', { total: total, rowsLen: rowsLen, sampleRow: (data && data.rows && data.rows[0]) });
                    } catch (ex) {}
                });
                table.on('load-error.bs.table', function (e, status, res) {
                    try { __ref_dbg('table load error', status, res); } catch (ex) {}
                });
            } catch (ex) {}

            // 在工具栏添加“生成推荐二维码”按钮（基于选中行）
            var $toolbar = $('#toolbar');
            if ($toolbar.length && $toolbar.find('.btn-referral-qrcode').length === 0) {
                var $btn = $('<a class="btn btn-success btn-referral-qrcode"><i class="fa fa-qrcode"></i> 生成推荐二维码</a>');
                $toolbar.append($btn);

                $btn.on('click', function () {
                    try { __ref_dbg('toolbar qrcode btn clicked'); } catch(e) {}
                    var selections = table.bootstrapTable('getSelections');
                    if (!selections || selections.length === 0) {
                        Toastr.warning('请先在列表中勾选一条记录');
                        return;
                    }
                    var row = selections[0];
                    var code = row.referral_code || row.code || '';
                    if (!code) {
                        Toastr.error('该记录缺少推荐码，无法生成二维码');
                        return;
                    }

                    Fast.api.ajax({
                        url: 'referral/qrcode',
                        data: { referral_code: code, page: 'pages/index/index' }
                    }, function (ret) {
                        try { __ref_dbg('qrcode success (toolbar)', ret); } catch(e) {}
                        var data = (ret && ret.data) ? ret.data : ret;
                        var rawUrl = (data && data.qrcode_url) ? data.qrcode_url : '';
                        var b64 = (data && data.qrcode_base64) ? data.qrcode_base64 : '';
                        var landUrl = (data && data.landing_url) ? data.landing_url : '';
                        if (!rawUrl) {
                            Toastr.error('二维码生成失败');
                            return false;
                        }

                        // 优先 base64；否则URL加时间戳防缓存
                        var imgUrl = rawUrl + (rawUrl.indexOf('?') === -1 ? ('?t=' + Date.now()) : ('&t=' + Date.now()));
                        var imgSrc = b64 ? b64 : imgUrl;

                        var html = ''
                            + '<div style="text-align:center;padding:10px;">'
                            + '<img src="' + imgSrc + '" alt="推荐二维码" style="max-width:280px;border:1px solid #eee;padding:6px;border-radius:6px;" onerror="this.onerror=null;this.style.display=\'none\';document.getElementById(\'ref-qrcode-fallback\').style.display=\'block\';" />'
                            + '<div id="ref-qrcode-fallback" style="display:none;margin-top:10px;" class="text-warning">图片未能显示，您可 <a href="' + imgUrl + '" target="_blank">在新窗口打开</a> 查看。</div>'
                            + '</div>'
                            + (landUrl ? ('<div class="input-group" style="margin-top:10px;">'
                            + '<input type="text" class="form-control referral-landing-url" value="' + landUrl + '" readonly />'
                            + '<span class="input-group-btn"><button class="btn btn-primary btn-copy-url" type="button">复制链接</button></span>'
                            + '</div>') : '');

                        Layer.open({
                            type: 1,
                            title: '推荐二维码',
                            area: ['360px', landUrl ? '460px' : '360px'],
                            content: '<div style="padding:15px;">' + html + '</div>'
                        });

                        $(document).off('click.copyReferralUrl').on('click.copyReferralUrl', '.btn-copy-url', function () {
                            var $input = $('.referral-landing-url');
                            $input[0].select();
                            document.execCommand('copy');
                            Toastr.success('已复制链接到剪贴板');
                        });

                        return false;
                    }, function (err) {
                        try { __ref_dbg('qrcode error (toolbar)', err); } catch(e) {}
                        var msg = (err && err.msg) ? err.msg : '生成失败';
                        Toastr.error(msg);
                        return false;
                    });
                });
            }

            // 当动作回退到 index 时，保证弹窗打开即可自动绑定二维码生成与预览
            try {
                $(document).off('shown.bs.modal.referralAuto').on('shown.bs.modal.referralAuto', function (e) {
                    var $modal = $(e.target);
                    if ($modal && $modal.find('#generate-code-form').length) {
                        try { __ref_dbg('auto bind generateCode on modal show'); } catch (ex) {}
                        // 触发一次绑定，确保表单提交成功后渲染预览与按钮
                        Controller.generateCode();
                    }
                });
            } catch (ex) {}
        },
        referral: function () {
            // 初始化表格
            var table = $("#table");

            // 统一：对齐订单页初始化
            Table.api.init({
                extend: {
                    index_url: 'referral/referral' + location.search,
                    add_url: 'referral/add',
                    edit_url: 'referral/edit',
                    del_url: 'referral/del',
                    multi_url: 'referral/multi',
                    import_url: 'referral/import',
                    table: 'referral'
                }
            });

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID'},
                        {field: 'referrer_username', title: '推荐人用户名', operate: 'LIKE'},
                        {field: 'referrer_nickname', title: '推荐人昵称', operate: 'LIKE'},
                        {field: 'referee_username', title: '被推荐人用户名', operate: 'LIKE'},
                        {field: 'referee_nickname', title: '被推荐人昵称', operate: 'LIKE'},
                        {field: 'referral_code', title: '推荐码', operate: 'LIKE'},
                        {field: 'device_id', title: '设备ID', operate: 'LIKE'},
                        {field: 'status', title: '状态', searchList: {"1":"正常","0":"隐藏"}, formatter: Table.api.formatter.status},
                        {field: 'createtime', title: '创建时间', operate:'RANGE', addclass:'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'remark', title: '备注'}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        reward: function () {
            // 初始化表格
            var table = $("#table");

            // 统一：对齐订单页初始化
            Table.api.init({
                extend: {
                    index_url: 'referral/reward' + location.search,
                    add_url: 'referral/add',
                    edit_url: 'referral/edit',
                    del_url: 'referral/del',
                    multi_url: 'referral/multi',
                    import_url: 'referral/import',
                    table: 'referral'
                }
            });

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: 'ID'},
                        {field: 'referrer_username', title: '推荐人用户名', operate: 'LIKE'},
                        {field: 'referrer_nickname', title: '推荐人昵称', operate: 'LIKE'},
                        {field: 'referee_username', title: '被推荐人用户名', operate: 'LIKE'},
                        {field: 'referee_nickname', title: '被推荐人昵称', operate: 'LIKE'},
                        {field: 'device_name', title: '设备名称', operate: 'LIKE'},
                        {field: 'reward_amount', title: '奖励金额', operate: 'BETWEEN'},
                        {field: 'reward_rate', title: '奖励比例(%)', operate: 'BETWEEN'},
                        {field: 'referee_profit', title: '被推荐人收益', operate: 'BETWEEN'},
                        {field: 'status', title: '状态', searchList: {"1":"正常","0":"隐藏"}, formatter: Table.api.formatter.status},
                        {field: 'createtime', title: '创建时间', operate:'RANGE', addclass:'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'remark', title: '备注'}
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        stats: function () {
            // 加载统计数据
            Controller.loadStats();
            
            // 绑定查询按钮事件
            $(document).on('click', '.btn-search-stats', function() {
                var referrerId = $('#referrer_id').val();
                Controller.loadStats(referrerId);
            });
        },
        config: function () {
            // 页面载入时拉取当前启用的配置并回显到表单
            Controller.loadActiveConfig();

            // 绑定保存与重置按钮
            $(document).on('click', '.btn-save-config', function () {
                Controller.saveConfig();
            });
            $(document).on('click', '.btn-reset', function () {
                var form = $('#config-form')[0];
                if (form) form.reset();
                Controller.loadActiveConfig();
            });

            // 绑定表单验证与事件
            Controller.api.bindevent();
        },
        // 统一提取首行数据，兼容多种返回结构
        pickFirstRow: function (resp) {
            try {
                // 先解析常见结构
                if (resp && resp.rows && resp.rows.length) {
                    return resp.rows[0];
                }
                if (resp && resp.data && resp.data.rows && resp.data.rows.length) {
                    return resp.data.rows[0];
                }
                if (resp && resp.data && Array.isArray(resp.data) && resp.data.length) {
                    return resp.data[0];
                }
                if (resp && Array.isArray(resp) && resp.length) {
                    return resp[0];
                }
            } catch (e) {}
            return null;
        },
        // 将配置项填充到表单
        fillForm: function (row) {
            if (!row) return;
            $('#name').val(row.name || '');
            $('#reward_rate').val(row.reward_rate != null ? row.reward_rate : '');
            $('#min_profit_amount').val(row.min_profit_amount != null ? row.min_profit_amount : '');
            $('#max_reward_amount').val(row.max_reward_amount != null ? row.max_reward_amount : '');
            $('#description').val(row.description || '');
            // 单选框：is_active
            var active = (row.is_active == null) ? 1 : parseInt(row.is_active, 10);
            $("input[name='is_active'][value='" + (active ? 1 : 0) + "']").prop('checked', true);
        },
        // 加载当前启用的配置（若无则回退为最新一条）
        loadActiveConfig: function () {
            var params = {
                filter: JSON.stringify({ is_active: 1 }),
                op: JSON.stringify({ is_active: '=' }),
                limit: 1,
                offset: 0,
                sort: 'id',
                order: 'desc'
            };
            Fast.api.ajax({
                url: 'referral/config',
                data: params,
                type: 'GET',
                loading: false,
                success: function (data, ret) {
                    var row = Controller.pickFirstRow(data || ret);
                    if (row) {
                        Controller.fillForm(row);
                    } else {
                        // 回退：取最新一条配置
                        Fast.api.ajax({
                            url: 'referral/config',
                            data: { limit: 1, offset: 0, sort: 'id', order: 'desc' },
                            type: 'GET',
                            loading: false,
                            success: function (data2, ret2) {
                                var row2 = Controller.pickFirstRow(data2 || ret2);
                                if (row2) Controller.fillForm(row2);
                            }
                        });
                    }
                }
            });
        },
        add: function () {
            Controller.createRelation();
        },
        edit: function () {
            Controller.generateCode();
        },
        // 兼容多种动作命名：generateCode / generate_code / generatecode
        generate_code: function () {
            Controller.generateCode();
        },
        generateCodeAction: function () {
            Controller.generateCode();
        },
        generatecode: function () {
            Controller.generateCode();
        },
        generateCode: function () {
            // 使用精确的表单选择器并提供成功/失败回调，避免弹窗直接显示JSON
            var $form = $('#generate-code-form');
            // 防止重复绑定：同一弹窗可能被动作路由与modal事件双重触发
            if (!$form.length) { return; }
            if ($form.data('refBindDone')) {
                try { __ref_dbg('generateCode skip duplicate bind'); } catch(e) {}
                return;
            }
            $form.data('refBindDone', true);

            try { __ref_dbg('generateCode bind form', $form && $form.length); } catch(e) {}
            Form.api.bindevent($form, function (data, ret) {
                try { __ref_dbg('form success ret', ret); } catch(e) {}
                try {
                    // 成功生成或返回推荐码，渲染二维码按钮与预览，并阻止默认关闭弹窗
                    var code = ret && ret.data && ret.data.referral_code ? ret.data.referral_code : '';
                    if (!code && ret && ret.msg) {
                        var m = ret.msg.match(/已有推荐码\s*[:：]\s*(\w+)/);
                        code = m && m[1] ? m[1] : '';
                    }
                    // 若解析出了推荐码，补充到按钮 data；但不论是否解析成功，都绑定点击事件，支持从表单/列表回退
                    var $container = $form.find('.form-group').first();
                    if (code && $container.find('.btn-generate-ref-qrcode').length === 0) {
                        $container.append('<button type="button" class="btn btn-info btn-embossed btn-generate-ref-qrcode" data-code="' + code + '" style="margin-left:10px;">生成推荐二维码</button>');
                    }
                    $(document).off('click.genRefQrcode').on('click.genRefQrcode', '.btn-generate-ref-qrcode', function () {
                        try { __ref_dbg('modal qrcode btn clicked'); } catch(e) {}
                        var page = 'pages/index/index';
                        var useCode = $(this).data('code') || code || '';
                        // 回退：尝试从列表选中行获取推荐码
                        if (!useCode) {
                            try {
                                var $table = $('#table');
                                var selections = $table.length ? $table.bootstrapTable('getSelections') : [];
                                if (selections && selections.length > 0) {
                                    var row = selections[0];
                                    useCode = row.referral_code || row.code || '';
                                }
                            } catch (ex) {}
                        }
                        // 进一步回退：若仍无推荐码，使用弹窗表单选择的用户ID，让服务层自行取码
                        var useUserId = 0;
                        try {
                            var uidVal = $form.find('[name="user_id"]').val();
                            useUserId = uidVal ? parseInt(uidVal, 10) : 0;
                        } catch (e) {}
                        if (!useUserId && !useCode) {
                            try {
                                var $table2 = $('#table');
                                var selections2 = $table2.length ? $table2.bootstrapTable('getSelections') : [];
                                if (selections2 && selections2.length > 0) {
                                    var row2 = selections2[0];
                                    useUserId = parseInt(row2.user_id || row2.id || 0, 10) || 0;
                                }
                            } catch (e) {}
                        }
                        if (!useCode && !useUserId) { Toastr.error('缺少推荐码或用户ID，无法生成二维码'); return false; }
                        var payload = { page: page };
                        if (useCode) payload.referral_code = useCode;
                        if (useUserId) payload.user_id = useUserId;
                        Fast.api.ajax({
                            url: 'referral/qrcode',
                            data: payload,
                        }, function (respData, ret) {
                            try { __ref_dbg('qrcode success (modal)', respData, ret); } catch(e) {}
                            if (respData && (respData.qrcode_url || respData.qrcode_base64)) {
                                // 优先base64；否则URL附加时间戳避免缓存
                                var rawUrl = respData.qrcode_url;
                                var b64 = respData.qrcode_base64 || '';
                                var imgUrl = rawUrl + (rawUrl.indexOf('?') === -1 ? ('?t=' + Date.now()) : ('&t=' + Date.now()));
                                    var imgSrc = b64 ? b64 : imgUrl;
                                    var landUrl = respData.landing_url || '';
                                    var html = '<div class="alert alert-success" style="margin-top:10px;">'
                                        + '<p><strong>二维码生成成功：</strong></p>'
                                        + '<img class="ref-qrcode-img" src="' + imgSrc + '" alt="推荐二维码" style="max-width:300px;border:1px solid #ddd;" onerror="this.onerror=null;this.style.display=\'none\';document.getElementById(\'ref-qrcode-fallback\').style.display=\'block\';" />'
                                        + '<div id="ref-qrcode-fallback" style="display:none;margin-top:10px;" class="text-warning">图片未能显示，您可 <a href="' + imgUrl + '" target="_blank">在新窗口打开</a> 查看。</div>'
                                        + (landUrl ? ('<p style="margin-top:10px;">推荐落地链接：<a href="' + landUrl + '" target="_blank">' + landUrl + '</a> '
                                        + '<button type="button" class="btn btn-xs btn-primary btn-copy-landing" data-text="' + landUrl.replace(/"/g, '&quot;') + '">复制链接</button>'
                                        + ' <a class="btn btn-xs btn-default" href="' + imgUrl + '" target="_blank">在新窗口打开二维码</a>'
                                        + '</p>') : ('<p style="margin-top:10px;">'
                                        + ' <a class="btn btn-xs btn-default" href="' + imgUrl + '" target="_blank">在新窗口打开二维码</a>'
                                        + '</p>'))
                                        + '</div>';
                                    $('.ref-qrcode-preview').remove();
                                    var $wrap = $('<div class="ref-qrcode-preview"></div>').html(html);
                                    var $modalBody = $form.closest('.modal-body');
                                    if ($modalBody.length) {
                                        $modalBody.prepend($wrap);
                                    } else {
                                        $container.after($wrap);
                                    }
                                    // 复制按钮事件
                                    $(document).off('click.copyLanding').on('click.copyLanding', '.btn-copy-landing', function () {
                                        var text = $(this).data('text');
                                        var $temp = $('<input type="text" style="position:absolute;left:-9999px;">').val(text);
                                        $('body').append($temp);
                                        $temp.select();
                                        try { document.execCommand('copy'); Toastr.success('复制成功'); } catch (e) { Toastr.error('复制失败'); }
                                        $temp.remove();
                                    });
                                    // 让预览滚入视口
                                    try { $wrap[0].scrollIntoView({behavior:'smooth', block:'nearest'}); } catch(e){}
                                } else {
                                    Toastr.error((ret && ret.msg) || '生成失败');
                                }
                                return false;
                            });
                        // 阻止默认消息与关闭弹窗
                        return false;
                    });
                } catch (e) {}
                // 未拿到推荐码，走默认流程
            }, function (data, ret) {
                try { __ref_dbg('form error ret', ret); } catch(e) {}
                // 错误场景：后端返回已有推荐码等信息，也进行二维码渲染并阻止默认错误弹窗
                try {
                    var msg = ret && ret.msg ? ret.msg : '';
                    var m = msg.match(/已有推荐码\s*[:：]\s*(\w+)/);
                    var code = m && m[1] ? m[1] : '';
                    if (!code && ret && ret.data && ret.data.referral_code) {
                        code = ret.data.referral_code;
                    }
                    // 错误分支也同样：尽力附加按钮 data-code，并统一绑定事件以支持回退到 user_id
                    var $containerErr = $form.find('.form-group').first();
                    if (code && $containerErr.find('.btn-generate-ref-qrcode').length === 0) {
                        $containerErr.append('<button type="button" class="btn btn-info btn-embossed btn-generate-ref-qrcode" data-code="' + code + '" style="margin-left:10px;">生成推荐二维码</button>');
                    }
                    $(document).off('click.genRefQrcodeErr').on('click.genRefQrcodeErr', '.btn-generate-ref-qrcode', function () {
                        var page = 'pages/index/index';
                        var useCode = $(this).data('code') || code || '';
                        if (!useCode) {
                            try {
                                var $table = $('#table');
                                var selections = $table.length ? $table.bootstrapTable('getSelections') : [];
                                if (selections && selections.length > 0) {
                                    var row = selections[0];
                                    useCode = row.referral_code || row.code || '';
                                }
                            } catch (e) {}
                        }
                        var useUserId = 0;
                        try {
                            var uidVal = $form.find('[name="user_id"]').val();
                            useUserId = uidVal ? parseInt(uidVal, 10) : 0;
                        } catch (e) {}
                        if (!useUserId && !useCode) {
                            try {
                                var $table2 = $('#table');
                                var selections2 = $table2.length ? $table2.bootstrapTable('getSelections') : [];
                                if (selections2 && selections2.length > 0) {
                                    var row2 = selections2[0];
                                    useUserId = parseInt(row2.user_id || row2.id || 0, 10) || 0;
                                }
                            } catch (e) {}
                        }
                        if (!useCode && !useUserId) { Toastr.error('缺少推荐码或用户ID，无法生成二维码'); return false; }
                        var payload = { page: page };
                        if (useCode) payload.referral_code = useCode;
                        if (useUserId) payload.user_id = useUserId;
                        Fast.api.ajax({
                            url: 'referral/qrcode',
                            data: payload,
                        }, function (respData, ret) {
                            try { __ref_dbg('qrcode success (error branch)', respData, ret); } catch(e) {}
                            if (respData && (respData.qrcode_url || respData.qrcode_base64)) {
                                var rawUrl = respData.qrcode_url;
                                var b64 = respData.qrcode_base64 || '';
                                var imgUrl = rawUrl + (rawUrl.indexOf('?') === -1 ? ('?t=' + Date.now()) : ('&t=' + Date.now()));
                                    var imgSrc = b64 ? b64 : imgUrl;
                                    var landUrl = respData.landing_url || '';
                                    var html = '<div class="alert alert-success" style="margin-top:10px;">'
                                        + '<p><strong>二维码生成成功：</strong></p>'
                                        + '<img class="ref-qrcode-img" src="' + imgSrc + '" alt="推荐二维码" style="max-width:300px;border:1px solid #ddd;" onerror="this.onerror=null;this.style.display=\'none\';document.getElementById(\'ref-qrcode-fallback\').style.display=\'block\';" />'
                                        + '<div id="ref-qrcode-fallback" style="display:none;margin-top:10px;" class="text-warning">图片未能显示，您可 <a href="' + imgUrl + '" target="_blank">在新窗口打开</a> 查看。</div>'
                                        + (landUrl ? ('<p style="margin-top:10px;">推荐落地链接：<a href="' + landUrl + '" target="_blank">' + landUrl + '</a> '
                                        + '<button type="button" class="btn btn-xs btn-primary btn-copy-landing" data-text="' + landUrl.replace(/"/g, '&quot;') + '">复制链接</button>'
                                        + ' <a class="btn btn-xs btn-default" href="' + imgUrl + '" target="_blank">在新窗口打开二维码</a>'
                                        + '</p>') : ('<p style="margin-top:10px;">'
                                        + ' <a class="btn btn-xs btn-default" href="' + imgUrl + '" target="_blank">在新窗口打开二维码</a>'
                                        + '</p>'))
                                        + '</div>';
                                    $('.ref-qrcode-preview').remove();
                                    var $wrap = $('<div class="ref-qrcode-preview"></div>').html(html);
                                    var $modalBody2 = $form.closest('.modal-body');
                                    if ($modalBody2.length) {
                                        $modalBody2.prepend($wrap);
                                    } else {
                                        $containerErr.after($wrap);
                                    }
                                    $(document).off('click.copyLandingErr').on('click.copyLandingErr', '.btn-copy-landing', function () {
                                        var text = $(this).data('text');
                                        var $temp = $('<input type="text" style="position:absolute;left:-9999px;">').val(text);
                                        $('body').append($temp);
                                        $temp.select();
                                        try { document.execCommand('copy'); Toastr.success('复制成功'); } catch (e) { Toastr.error('复制失败'); }
                                        $temp.remove();
                                    });
                                    try { $wrap[0].scrollIntoView({behavior:'smooth', block:'nearest'}); } catch(e){}
                                } else {
                                    try { __ref_dbg('qrcode not ok (error branch)', ret && ret.msg); } catch(e) {}
                                    Toastr.error((ret && ret.msg) || '生成失败');
                                }
                                return false;
                            });
                        return false;
                    });
                } catch (e) {}
                // 没有解析到推荐码，允许默认错误提示
            });
        },
        createRelation: function () {
            Form.api.bindevent($("form[role=form]"));
            // 推荐码输入规范化：去空格、转大写
            $(document).on('blur', '#referral_code', function(){
                var v = $(this).val();
                if (v) $(this).val($.trim(v).toUpperCase());
            });
        },
        loadStats: function(referrerId) {
            var url = 'referral/stats';
            var data = {};
            if (referrerId) {
                data.referrer_id = referrerId;
            }

            // 正确使用 Fast.api.ajax 的成功/失败回调参数
            Fast.api.ajax(
                { url: url, data: data },
                function (respData, ret) {
                    // ret.code === 1 表示成功；respData 即后端返回的 data
                    Controller.renderStats(respData || {});
                    return false; // 阻止默认提示
                },
                function (errData, ret) {
                    Toastr.error((ret && ret.msg) ? ret.msg : '统计数据加载失败');
                }
            );
        },
        renderStats: function(data) {
            if (data.stats) {
                // 渲染个人统计
                $('#total-reward').text(data.stats.total_reward);
                $('#today-reward').text(data.stats.today_reward);
                $('#month-reward').text(data.stats.month_reward);
                $('#referee-count').text(data.stats.referee_count);
            } else {
                // 渲染全局统计
                $('#global-total-reward').text(data.total_reward);
                $('#global-total-relations').text(data.total_relations);
                $('#global-today-reward').text(data.today_reward);
                
                // 渲染排行榜
                var html = '';
                $.each(data.top_referrers, function(index, item) {
                    html += '<tr>';
                    html += '<td>' + (index + 1) + '</td>';
                    html += '<td>' + item.username + '</td>';
                    html += '<td>' + item.nickname + '</td>';
                    html += '<td>' + item.reward_count + '</td>';
                    html += '<td>' + item.total_reward + '</td>';
                    html += '</tr>';
                });
                $('#top-referrers-tbody').html(html);
            }
        },
        saveConfig: function() {
            var form = $('#config-form');
            var data = form.serialize();
            var btn = $('.btn-save-config');
            // 已移除调试面板与日志
            
            // 防止重复提交
            if (btn.hasClass('disabled')) {
                return false;
            }
            
            // 设置按钮加载状态
            btn.addClass('disabled').text('保存中...');

            // 与权限节点一致，提交到 referral/config/save
            Fast.api.ajax({
                url: 'referral/config/save',
                data: data,
                type: 'POST',
                loading: false, // 禁用默认的layer loading
                success: function(data, ret) {
                    // 恢复按钮状态
                    btn.removeClass('disabled').text('保存配置');
                    // 已移除调试日志
                    // 兼容返回为纯字符串"success"或JSON字符串的场景
                    var code = 0, msg = '';
                    try {
                        if (typeof ret === 'string') {
                            // 先尝试解析为JSON
                            try { ret = JSON.parse(ret); } catch (e) {}
                        }
                        if (ret && typeof ret === 'object') {
                            code = ret.code || 0;
                            msg = ret.msg || '';
                        } else if (typeof ret === 'string') {
                            if (ret.toLowerCase() === 'success') {
                                code = 1; msg = '保存成功';
                            } else {
                                msg = ret;
                            }
                        }
                    } catch (e) {}

                    if (code === 1) {
                        Toastr.success(msg || '保存成功');
                        // 回显最新启用配置
                        Controller.loadActiveConfig();
                    } else {
                        Toastr.error(msg || '保存失败');
                    }
                },
                error: function(xhr, status, error) {
                    // 恢复按钮状态
                    btn.removeClass('disabled').text('保存配置');
                    Toastr.error('网络错误，请稍后重试');
                    // 已移除调试日志
                }
            });
        },
        api: {
            bindevent: function () {
                Form.api.bindevent($("form[role=form]"));
            }
        }
    };
    try { window.ReferralController = Controller; if (typeof __ref_dbg === 'function') { __ref_dbg('controller exposed'); } } catch(e){}
    return Controller;
});