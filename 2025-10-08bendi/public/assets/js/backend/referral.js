define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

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

            // 在工具栏添加“生成推荐二维码”按钮（基于选中行）
            var $toolbar = $('#toolbar');
            if ($toolbar.length && $toolbar.find('.btn-referral-qrcode').length === 0) {
                var $btn = $('<a class="btn btn-success btn-referral-qrcode"><i class="fa fa-qrcode"></i> 生成推荐二维码</a>');
                $toolbar.append($btn);

                $btn.on('click', function () {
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
                        var data = (ret && ret.data) ? ret.data : ret;
                        var imgUrl = (data && data.qrcode_url) ? data.qrcode_url : '';
                        var landUrl = (data && data.landing_url) ? data.landing_url : '';
                        if (!imgUrl) {
                            Toastr.error('二维码生成失败');
                            return false;
                        }

                        var html = ''
                            + '<div style="text-align:center;padding:10px;">'
                            + '<img src="' + imgUrl + '" alt="推荐二维码" style="max-width:280px;border:1px solid #eee;padding:6px;border-radius:6px;" />'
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
                        var msg = (err && err.msg) ? err.msg : '生成失败';
                        Toastr.error(msg);
                        return false;
                    });
                });
            }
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
                        {field: 'operate', title: '操作', table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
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
        // 新增：视图动作 generate_code 对应方法
        generate_code: function () {
            Controller.generateCode();
        },
        generateCode: function () {
            // 使用精确的表单选择器并提供成功/失败回调，避免弹窗直接显示JSON
            var $form = $('#generate-code-form');
            Form.api.bindevent($form, function (data, ret) {
                try {
                    // 成功生成或返回推荐码，渲染二维码按钮与预览，并阻止默认关闭弹窗
                    var code = ret && ret.data && ret.data.referral_code ? ret.data.referral_code : '';
                    if (!code && ret && ret.msg) {
                        var m = ret.msg.match(/已有推荐码\s*[:：]\s*(\w+)/);
                        code = m && m[1] ? m[1] : '';
                    }
                    if (code) {
                        var $container = $('.form-group:last');
                        if ($container.find('.btn-generate-ref-qrcode').length === 0) {
                            $container.append('<button type="button" class="btn btn-info btn-embossed btn-generate-ref-qrcode" style="margin-left:10px;">生成推荐二维码</button>');
                        }
                        $(document).off('click.genRefQrcode').on('click.genRefQrcode', '.btn-generate-ref-qrcode', function () {
                            var page = 'pages/index/index';
                            Fast.api.ajax({
                                url: 'referral/qrcode',
                                data: { referral_code: code, page: page },
                            }, function (resp) {
                                if (resp.code === 1 && resp.data && resp.data.qrcode_url) {
                                    var html = '<div class="alert alert-success" style="margin-top:10px;">'
                                        + '<p><strong>二维码生成成功：</strong></p>'
                                        + '<img src="' + resp.data.qrcode_url + '" alt="推荐二维码" style="max-width:300px;border:1px solid #ddd;" />'
                                        + (resp.data.landing_url ? ('<p style="margin-top:10px;">推荐落地链接：<a href="' + resp.data.landing_url + '" target="_blank">' + resp.data.landing_url + '</a> '
                                        + '<button type="button" class="btn btn-xs btn-primary btn-copy-landing" data-text="' + resp.data.landing_url.replace(/"/g, '&quot;') + '">复制链接</button></p>') : '')
                                        + '</div>';
                                    $('.ref-qrcode-preview').remove();
                                    var $wrap = $('<div class="ref-qrcode-preview"></div>').html(html);
                                    $container.append($wrap);
                                    $(document).off('click.copyLanding').on('click.copyLanding', '.btn-copy-landing', function () {
                                        var text = $(this).data('text');
                                        var $temp = $('<input type="text" style="position:absolute;left:-9999px;">').val(text);
                                        $('body').append($temp);
                                        $temp.select();
                                        try { document.execCommand('copy'); Backend.api.toast('复制成功'); } catch (e) { Backend.api.toast('复制失败'); }
                                        $temp.remove();
                                    });
                                } else {
                                    Backend.api.toast(resp.msg || '生成失败');
                                }
                                return false;
                            });
                        });
                        // 阻止默认消息与关闭弹窗
                        return false;
                    }
                } catch (e) {}
                // 未拿到推荐码，走默认流程
            }, function (data, ret) {
                // 错误场景：后端返回已有推荐码等信息，也进行二维码渲染并阻止默认错误弹窗
                try {
                    var msg = ret && ret.msg ? ret.msg : '';
                    var m = msg.match(/已有推荐码\s*[:：]\s*(\w+)/);
                    var code = m && m[1] ? m[1] : '';
                    if (!code && ret && ret.data && ret.data.referral_code) {
                        code = ret.data.referral_code;
                    }
                    if (code) {
                        var $container = $('.form-group:last');
                        if ($container.find('.btn-generate-ref-qrcode').length === 0) {
                            $container.append('<button type="button" class="btn btn-info btn-embossed btn-generate-ref-qrcode" style="margin-left:10px;">生成推荐二维码</button>');
                        }
                        $(document).off('click.genRefQrcodeErr').on('click.genRefQrcodeErr', '.btn-generate-ref-qrcode', function () {
                            var page = 'pages/index/index';
                            Fast.api.ajax({
                                url: 'referral/qrcode',
                                data: { referral_code: code, page: page },
                            }, function (resp) {
                                if (resp.code === 1 && resp.data && resp.data.qrcode_url) {
                                    var html = '<div class="alert alert-success" style="margin-top:10px;">'
                                        + '<p><strong>二维码生成成功：</strong></p>'
                                        + '<img src="' + resp.data.qrcode_url + '" alt="推荐二维码" style="max-width:300px;border:1px solid #ddd;" />'
                                        + (resp.data.landing_url ? ('<p style="margin-top:10px;">推荐落地链接：<a href="' + resp.data.landing_url + '" target="_blank">' + resp.data.landing_url + '</a> '
                                        + '<button type="button" class="btn btn-xs btn-primary btn-copy-landing" data-text="' + resp.data.landing_url.replace(/"/g, '&quot;') + '">复制链接</button></p>') : '')
                                        + '</div>';
                                    $('.ref-qrcode-preview').remove();
                                    var $wrap = $('<div class="ref-qrcode-preview"></div>').html(html);
                                    $container.append($wrap);
                                    $(document).off('click.copyLandingErr').on('click.copyLandingErr', '.btn-copy-landing', function () {
                                        var text = $(this).data('text');
                                        var $temp = $('<input type="text" style="position:absolute;left:-9999px;">').val(text);
                                        $('body').append($temp);
                                        $temp.select();
                                        try { document.execCommand('copy'); Backend.api.toast('复制成功'); } catch (e) { Backend.api.toast('复制失败'); }
                                        $temp.remove();
                                    });
                                } else {
                                    Backend.api.toast(resp.msg || '生成失败');
                                }
                                return false;
                            });
                        });
                        return false;
                    }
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

            Fast.api.ajax({
                url: url,
                data: data,
                success: function(data) {
                    if (data.code === 1) {
                        Controller.renderStats(data.data);
                    } else {
                        Toastr.error(data.msg);
                    }
                }
            });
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
    return Controller;
});