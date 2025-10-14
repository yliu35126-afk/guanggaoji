define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {
    var Controller = {
        config: function () {
            var $form = $('#config-form');

            function pickFirstRow(payload) {
                try {
                    if (!payload) return null;
                    // 常见返回形态：{total, rows}
                    if (payload.rows && Array.isArray(payload.rows)) {
                        return payload.rows.length ? payload.rows[0] : null;
                    }
                    // Fast.api.ajax 兼容：{data: {total, rows}}
                    if (payload.data && payload.data.rows && Array.isArray(payload.data.rows)) {
                        return payload.data.rows.length ? payload.data.rows[0] : null;
                    }
                    // 兜底：数组本身
                    if (Array.isArray(payload)) {
                        return payload.length ? payload[0] : null;
                    }
                } catch (e) {}
                return null;
            }

            function fillForm(row) {
                if (!row) return;
                // 动态补充隐藏的ID字段，便于更新现有配置
                var $idInput = $form.find('input[name="id"]');
                if ($idInput.length === 0) {
                    $idInput = $('<input type="hidden" name="id" />').appendTo($form);
                }
                $idInput.val(row.id || '');

                $('#name').val(row.name || '');
                $('#reward_rate').val(row.reward_rate != null ? row.reward_rate : '10.00');
                $('#min_profit_amount').val(row.min_profit_amount != null ? row.min_profit_amount : '0.00');
                $('#max_reward_amount').val(row.max_reward_amount != null ? row.max_reward_amount : '0.00');
                $('#description').val(row.description || '');
                // 单选框设置
                var active = (row.is_active != null ? parseInt(row.is_active, 10) : 1);
                $form.find('input[name="is_active"][value="' + (active === 1 ? '1' : '0') + '"]').prop('checked', true);
            }

            function loadActiveConfig() {
                Fast.api.ajax({
                    url: Fast.api.fixurl('referral/config'),
                    data: {
                        filter: JSON.stringify({ is_active: '1' }),
                        op: JSON.stringify({ is_active: '=' }),
                        sort: 'id',
                        order: 'desc',
                        limit: 1
                    },
                    type: 'GET'
                }, function (data, ret) {
                    var row = pickFirstRow(data) || pickFirstRow(ret);
                    if (row) { fillForm(row); }
                    return false; // 不自动关闭层
                }, function (data, ret) {
                    // 忽略错误以保证页面可用
                    return false;
                });
            }

            // 保存配置
            $('.btn-save-config').on('click', function () {
                // 收集表单数据
                var payload = $form.serialize();
                Fast.api.ajax({
                    url: Fast.api.fixurl('referral/config'),
                    data: payload,
                    type: 'POST'
                }, function (data, ret) {
                    var msg = (ret && ret.msg) ? ret.msg : ((data && data.msg) ? data.msg : '保存成功');
                    Toastr.success(msg);
                    // 重新加载最新配置用于回显
                    loadActiveConfig();
                    return false; // 不自动关闭层
                }, function (data, ret) {
                    var msg = (ret && ret.msg) ? ret.msg : ((data && data.msg) ? data.msg : '保存失败');
                    Toastr.error(msg);
                    return false;
                });
            });

            // 重置表单（恢复为当前启用配置）
            $('.btn-reset').on('click', function () {
                $form[0].reset();
                loadActiveConfig();
            });

            // 绑定默认表单行为
            Form.api.bindevent($form);

            // 初始化加载当前启用配置
            loadActiveConfig();
        }
    };

    return Controller;
});