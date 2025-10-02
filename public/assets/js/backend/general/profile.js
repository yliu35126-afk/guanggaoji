define(['jquery', 'bootstrap', 'backend', 'table', 'form', 'upload'], function ($, undefined, Backend, Table, Form, Upload) {

    var Controller = {
        index: function () {

            // 初始化表格参数配置
            Table.api.init({
                search: true,
                advancedSearch: true,
                pagination: true,
                extend: {
                    "index_url": "general/profile/index",
                    "add_url": "",
                    "edit_url": "",
                    "del_url": "",
                    "multi_url": "",
                }
            });

            var table = $("#table");

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                columns: [
                    [
                        {field: 'id', title: 'ID'},
                        {field: 'title', title: __('Title')},
                        {field: 'url', title: __('Url'), align: 'left', formatter: Table.api.formatter.url},
                        {field: 'ip', title: __('ip'), formatter:Table.api.formatter.search},
                        {field: 'createtime', title: __('Createtime'), formatter: Table.api.formatter.datetime, operate: 'RANGE', addclass: 'datetimerange', sortable: true},
                    ]
                ],
                commonSearch: false
            });

            // 为表格绑定事件
            Table.api.bindevent(table);//当内容渲染完成后

            // 给上传按钮添加上传成功事件（增加预览与存在性校验）
            $("#faupload-avatar").data("upload-success", function (data) {
                var rawUrl = data.url; // 形如 /uploads/2025/09/xxx.png
                var url = Backend.api.cdnurl(rawUrl);
                var img = new Image();
                img.onload = function () {
                    // 资源可用，展示预览并写回隐藏字段
                    $(".profile-user-img").prop("src", url);
                    $("#c-avatar").val(rawUrl);
                    Toastr.success("上传成功，已预览");
                };
                img.onerror = function () {
                    // 资源不可用，回退默认头像并写回默认值
                    $(".profile-user-img").prop("src", "/assets/img/default-avatar.svg");
                    $("#c-avatar").val('/assets/img/default-avatar.svg');
                    Toastr.error("上传文件不可用，已回退默认头像");
                };
                // 加随机时间戳避免缓存影响存在性校验
                img.src = url + (url.indexOf('?') > -1 ? '&' : '?') + 't=' + Date.now();
            });

            // 给表单绑定事件
            Form.api.bindevent($("#update-form"), function () {
                $("input[name='row[password]']").val('');
                var current = $("#c-avatar").val();
                if (!current) {
                    $("#c-avatar").val('/assets/img/default-avatar.svg');
                }
                var url = Backend.api.cdnurl($("#c-avatar").val());
                top.window.$(".user-panel .image img,.user-menu > a > img,.user-header > img").prop("src", url);
                return true;
            });

            // 绑定提现按钮点击事件
            $(document).on('click', '.btn-withdraw', function() {
                var adminId = $(this).data('id');
                Fast.api.open('auth/admin/withdraw?id=' + adminId, '个人提现', {
                    area: ['800px', '600px']
                });
            });
        },
    };
    return Controller;
});
