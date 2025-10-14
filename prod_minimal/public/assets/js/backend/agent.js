define(['jquery', 'bootstrap', 'backend', 'table', 'form', 'bootstrap-select'], function ($, undefined, Backend, Table, Form) {
    var Controller = {
        index: function () {
            // 初始化表格扩展配置
            Table.api.init({
                extend: {
                    index_url: 'agent/index',
                    add_url: 'agent/add',
                    edit_url: 'agent/edit',
                    del_url: 'agent/del',
                    multi_url: 'agent/multi',
                    import_url: 'agent/import',
                    table: 'agent'
                }
            });

            var table = $('#table');

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {field: 'state', checkbox: true},
                        {field: 'id', title: 'ID', operate: false},
                        {field: 'agent_code', title: '代理编码', operate: 'LIKE %...%'},
                        {field: 'agent_name', title: '代理名称', operate: 'LIKE %...%'},
                        {field: 'agent_type_text', title: '代理类型', operate: false},
                        {field: 'province_name', title: '省份', operate: 'LIKE %...%'},
                        {field: 'city_name', title: '城市', operate: 'LIKE %...%'},
                        {field: 'district_name', title: '区县', operate: 'LIKE %...%'},
                        {field: 'contact_person', title: '联系人', operate: 'LIKE %...%'},
                        {field: 'contact_phone', title: '联系电话', operate: 'LIKE %...%'},
                        {field: 'contact_email', title: '联系邮箱', operate: 'LIKE %...%'},
                        // 替换分成比例为设备数量
                        {field: 'device_count', title: '设备数量', operate: false},
                        {field: 'level', title: '级别', operate: 'BETWEEN'},
                        {field: 'status', title: '状态', formatter: Table.api.formatter.status},
                        {field: 'createtime', title: '创建时间', operate: 'RANGE', addclass: 'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'updatetime', title: '更新时间', operate: 'RANGE', addclass: 'datetimerange', formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: '操作', table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            // 绑定事件（需要在初始化之后）
            Table.api.bindevent(table);

            // 导入地区数据按钮（仅管理员可见，调用 agent/importAreas）
            $('#toolbar').on('click', '.btn-import-areas', function () {
                Fast.api.ajax({
                    url: Backend.api.fixurl('agent/importAreas'),
                    type: 'POST'
                }, function (data, ret) {
                    Toastr && Toastr.success(__('Import successful'));
                    // 导入后刷新地区相关缓存和列表
                    table.bootstrapTable('refresh');
                }, function (error) {
                    console.error('Import areas failed:', error);
                });
            });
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

                // 省市区联动（视图存在对应字段时才执行）
                var $province = $('#c-province_code');
                var $city = $('#c-city_code');
                var $district = $('#c-district_code');
                if ($province.length) {
                    var currentProvince = $province.data('current-code') || '';
                    var currentCity = $city.data('current-code') || '';
                    var currentDistrict = $district.data('current-code') || '';

                    function refreshSelect($sel, items, selectedCode, placeholder) {
                        var html = '<option value="">' + placeholder + '</option>';
                        $.each(items || [], function (i, item) {
                            var selected = (selectedCode && String(item.code) === String(selectedCode)) ? ' selected' : '';
                            html += '<option value="' + item.code + '"' + selected + '>' + item.name + '</option>';
                        });
                        $sel.html(html);
                        // 安全刷新：仅在插件可用时刷新；若未初始化则先初始化
                        if ($.fn.selectpicker) {
                            if (!$sel.data('selectpicker')) {
                                $sel.selectpicker();
                            }
                            $sel.selectpicker('refresh');
                        }
                    }

                    function loadProvinces(selectedCode) {
                        $.ajax({
                            url: Backend.api.fixurl('agent/getProvinceList'),
                            method: 'GET',
                            dataType: 'json'
                        }).done(function (res) {
                            if (res && res.code === 1) {
                                refreshSelect($province, res.data, selectedCode, __('Please select province'));
                                var pn = $province.find('option:selected').text();
                                $('#c-province_name').val(pn && pn !== __('Please select province') ? pn : '');
                                if (selectedCode) {
                                    loadCities(selectedCode, currentCity);
                                }
                            }
                        }).fail(function (xhr, status, error) {
                            console.error('Failed to load provinces:', status, error);
                        });
                    }

                    function loadCities(provinceCode, selectedCityCode) {
                        if (!provinceCode) {
                            refreshSelect($city, [], '', __('Please select city'));
                            refreshSelect($district, [], '', __('Please select district'));
                            $('#c-city_name').val('');
                            $('#c-district_name').val('');
                            return;
                        }
                        $.ajax({
                            url: Backend.api.fixurl('agent/getCities'),
                            method: 'GET',
                            dataType: 'json',
                            data: { province_code: provinceCode }
                        }).done(function (res) {
                            if (res && res.code === 1) {
                                refreshSelect($city, res.data, selectedCityCode, __('Please select city'));
                                var cn = $city.find('option:selected').text();
                                $('#c-city_name').val(cn && cn !== __('Please select city') ? cn : '');
                                if (selectedCityCode) {
                                    loadDistricts(selectedCityCode, currentDistrict);
                                } else {
                                    refreshSelect($district, [], '', __('Please select district'));
                                    $('#c-district_name').val('');
                                }
                            }
                        }).fail(function (xhr, status, error) {
                            console.error('Failed to load cities:', status, error);
                        });
                    }

                    function loadDistricts(cityCode, selectedDistrictCode) {
                        if (!cityCode) {
                            refreshSelect($district, [], '', __('Please select district'));
                            $('#c-district_name').val('');
                            return;
                        }
                        $.ajax({
                            url: Backend.api.fixurl('agent/getDistricts'),
                            method: 'GET',
                            dataType: 'json',
                            data: { city_code: cityCode }
                        }).done(function (res) {
                            if (res && res.code === 1) {
                                refreshSelect($district, res.data, selectedDistrictCode, __('Please select district'));
                                var dn = $district.find('option:selected').text();
                                $('#c-district_name').val(dn && dn !== __('Please select district') ? dn : '');
                            }
                        }).fail(function (xhr, status, error) {
                            console.error('Failed to load districts:', status, error);
                        });
                    }

                    // 初始加载（含编辑页预选）
                    loadProvinces(currentProvince);

                    // 变更事件
                    $province.on('change', function () {
                        var code = $(this).val();
                        var name = $(this).find('option:selected').text();
                        $('#c-province_name').val(name && name !== __('Please select province') ? name : '');
                        currentProvince = code;
                        currentCity = '';
                        currentDistrict = '';
                        loadCities(code, '');
                    });

                    $city.on('change', function () {
                        var code = $(this).val();
                        var name = $(this).find('option:selected').text();
                        $('#c-city_name').val(name && name !== __('Please select city') ? name : '');
                        currentCity = code;
                        currentDistrict = '';
                        loadDistricts(code, '');
                    });

                    $district.on('change', function () {
                        var name = $(this).find('option:selected').text();
                        $('#c-district_name').val(name && name !== __('Please select district') ? name : '');
                    });

                    // 根据代理类型限制下拉可用性
                    var $agentType = $('#c-agent_type');
                    if ($agentType.length) {
                        function applyAgentType(type) {
                            if (type === 'province') {
                                $city.prop('disabled', true);
                                $district.prop('disabled', true);
                                if ($.fn.selectpicker) {
                                    $city.data('selectpicker') && $city.selectpicker('refresh');
                                    $district.data('selectpicker') && $district.selectpicker('refresh');
                                }
                            } else if (type === 'city') {
                                $city.prop('disabled', false);
                                $district.prop('disabled', true);
                                if ($.fn && $.fn.selectpicker) {
                                    $city.data('selectpicker') && $city.selectpicker('refresh');
                                    $district.data('selectpicker') && $district.selectpicker('refresh');
                                }
                            } else {
                                $city.prop('disabled', false);
                                $district.prop('disabled', false);
                                if ($.fn.selectpicker) {
                                    $city.data('selectpicker') && $city.selectpicker('refresh');
                                    $district.data('selectpicker') && $district.selectpicker('refresh');
                                }
                            }
                        }
                        applyAgentType($agentType.val());
                        $agentType.on('change', function () {
                            applyAgentType($(this).val());
                        });
                    }
                }
            }
        },
        region: function () {
            // 地域管理表格：使用 fa_area 数据源
            Table.api.init({
                extend: {
                    index_url: 'agent/region',
                    table: 'area'
                }
            });
            var table = $('#table');
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'id',
                columns: [[
                    {field: 'state', checkbox: true},
                    {field: 'id', title: 'ID', operate: false},
                    {field: 'name', title: __('Area Name'), operate: 'LIKE %...%'},
                    {field: 'level', title: __('Area Level'), operate: 'BETWEEN'},
                    {field: 'pid', title: __('Parent ID'), operate: 'BETWEEN'}
                ]]
            });
            Table.api.bindevent(table);
        }
    };
    return Controller;
});