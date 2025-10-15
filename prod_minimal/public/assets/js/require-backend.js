// 若页面已通过 <script> 提前加载 jQuery（例如为兼容早期全局依赖脚本），在此注册为 AMD 模块，避免重复加载
(function(){
    try {
        if (window.jQuery && typeof define === 'function' && !define.amdRegisteredJQuery) {
            define('jquery', [], function(){ return window.jQuery; });
            // 标记避免重复注册
            define.amdRegisteredJQuery = true;
        }
    } catch (e) {}
})();

require.config({
    urlArgs: "v=" + requirejs.s.contexts._.config.config.site.version,
    packages: [{
        name: 'moment',
        location: '../libs/moment',
        main: 'moment'
    }],
    include: ['css', 'layer', 'toastr', 'fast', 'backend', 'backend-init', 'table', 'form', 'dragsort', 'addtabs', 'selectpage', 'bootstrap-daterangepicker'],
    paths: {
        // 语言包路径：后台管理系统使用 admin 模块的 Ajax::lang（PATH_INFO，不加 /admin 前缀）
        'lang': (function(){
            var cfg = requirejs.s.contexts._.config.config;
            var base = (cfg.moduleurl && cfg.moduleurl !== '/') ? cfg.moduleurl : '/gWRGDVqZTd.php';
            // 正确的 PATH_INFO：/gWRGDVqZTd.php/ajax/lang
            return base + '/ajax/lang?callback=define&controllername=' + cfg.controllername + '&lang=' + cfg.language;
        })(),
        'fast': 'fast',
        'form': 'require-form',
        'table': 'require-table',
        'upload': 'require-upload',
        'dropzone': 'dropzone.min',
        'echarts': 'echarts.min',
        'echarts-theme': 'echarts-theme',
        'adminlte': 'adminlte',
        'bootstrap-table-commonsearch': 'bootstrap-table-commonsearch',
        'bootstrap-table-template': 'bootstrap-table-template',
        // 如果已在上面将全局 jQuery 注册为模块，则此路径不会再次触发加载；否则按需从 libs 加载
        'jquery': '../libs/jquery/dist/jquery.min',
        'bootstrap': '../libs/bootstrap/dist/js/bootstrap.min',
        'bootstrap-datetimepicker': '../libs/eonasdan-bootstrap-datetimepicker/build/js/bootstrap-datetimepicker.min',
        'bootstrap-daterangepicker': '../libs/bootstrap-daterangepicker/daterangepicker',
        'bootstrap-select': '../libs/bootstrap-select/dist/js/bootstrap-select.min',
        'bootstrap-select-lang': '../libs/bootstrap-select/dist/js/i18n/defaults-zh_CN',
        'bootstrap-table': '../libs/bootstrap-table/dist/bootstrap-table.min',
        'bootstrap-table-export': '../libs/bootstrap-table/dist/extensions/export/bootstrap-table-export.min',
        'bootstrap-table-fixed-columns': '../libs/bootstrap-table/dist/extensions/fixed-columns/bootstrap-table-fixed-columns',
        'bootstrap-table-mobile': '../libs/bootstrap-table/dist/extensions/mobile/bootstrap-table-mobile',
        'bootstrap-table-lang': '../libs/bootstrap-table/dist/locale/bootstrap-table-zh-CN',
        'bootstrap-table-jumpto': '../libs/bootstrap-table/dist/extensions/page-jumpto/bootstrap-table-jumpto',
        'bootstrap-slider': '../libs/bootstrap-slider/bootstrap-slider',
        'tableexport': '../libs/tableExport.jquery.plugin/tableExport.min',
        'dragsort': '../libs/fastadmin-dragsort/jquery.dragsort',
        'sortable': '../libs/Sortable/Sortable.min',
        'addtabs': '../libs/fastadmin-addtabs/jquery.addtabs',
        'slimscroll': '../libs/jquery-slimscroll/jquery.slimscroll',
        'validator': '../libs/nice-validator/dist/jquery.validator',
        'validator-lang': '../libs/nice-validator/dist/local/zh-CN',
        'toastr': '../libs/toastr/toastr',
        'jstree': '../libs/jstree/dist/jstree.min',
        'layer': '../libs/fastadmin-layer/dist/layer',
        'cookie': '../libs/jquery.cookie/jquery.cookie',
        'cxselect': '../libs/fastadmin-cxselect/js/jquery.cxselect',
        'template': '../libs/art-template/dist/template-native',
        'selectpage': '../libs/fastadmin-selectpage/selectpage',
        'citypicker': '../libs/fastadmin-citypicker/dist/js/city-picker.min',
        'citypicker-data': '../libs/fastadmin-citypicker/dist/js/city-picker.data',
        // Socket.IO 客户端（使用CDN并提供本地回退，避免匿名define冲突）
        'socket.io': ['https://cdn.socket.io/4.7.2/socket.io.min', '../libs/socket.io/socket.io.min'],
    },
    shim: {
        'addons': ['backend'],
        'bootstrap': ['jquery'],
        'bootstrap-table': {
            deps: ['bootstrap'],
            exports: '$.fn.bootstrapTable'
        },
        'bootstrap-table-lang': {
            deps: ['bootstrap-table'],
            exports: '$.fn.bootstrapTable.defaults'
        },
        'bootstrap-table-export': {
            deps: ['bootstrap-table'],
            exports: '$.fn.bootstrapTable.defaults'
        },
        'bootstrap-table-fixed-columns': {
            deps: ['bootstrap-table'],
            exports: '$.fn.bootstrapTable.defaults'
        },
        'bootstrap-table-mobile': {
            deps: ['bootstrap-table'],
            exports: '$.fn.bootstrapTable.defaults'
        },
        'bootstrap-table-advancedsearch': {
            deps: ['bootstrap-table'],
            exports: '$.fn.bootstrapTable.defaults'
        },
        'bootstrap-table-commonsearch': {
            deps: ['bootstrap-table'],
            exports: '$.fn.bootstrapTable.defaults'
        },
        'bootstrap-table-template': {
            deps: ['bootstrap-table', 'template'],
            exports: '$.fn.bootstrapTable.defaults'
        },
        'bootstrap-table-jumpto': {
            deps: ['bootstrap-table'],
            exports: '$.fn.bootstrapTable.defaults'
        },
        'tableexport': {
            deps: ['jquery'],
            exports: '$.fn.extend'
        },
        'slimscroll': {
            deps: ['jquery'],
            exports: '$.fn.extend'
        },
        'adminlte': {
            deps: ['bootstrap', 'slimscroll'],
            exports: '$.AdminLTE'
        },
        'bootstrap-daterangepicker': [
            'moment/locale/zh-cn'
        ],
        'bootstrap-datetimepicker': [
            'moment/locale/zh-cn',
        ],
        'bootstrap-select-lang': ['bootstrap-select'],
        'jstree': ['css!../libs/jstree/dist/themes/default/style.css'],
        'validator-lang': ['validator'],
        'citypicker': ['citypicker-data', 'css!../libs/fastadmin-citypicker/dist/css/city-picker.css']
        ,
        // 将 Socket.IO 作为非AMD模块，导出全局 io，避免匿名define导致的模块名称不匹配
        'socket.io': {
            exports: 'io'
        }
    },
    baseUrl: requirejs.s.contexts._.config.config.site.cdnurl + '/assets/js/',
    map: { '*': { 'css': '../libs/require-css/css.min' } },
    waitSeconds: 60,
    charset: 'utf-8'
});

// 全局RequireJS错误捕获（含中止/脚本错误）
requirejs.onError = function (err) {
    try {
        console.error('[RequireJS.onError]', err);
        window.__RequireJSOnError = err;
        var msg = err && err.message ? err.message : 'RequireJS error';
        if (window.toastr) { window.toastr.error(msg); }
    } catch (e) {}
};

require(['jquery', 'bootstrap'], function ($, undefined) {
    var Config = requirejs.s.contexts._.config.config;
    window.Config = Config;
    var paths = {};
    // 修复语言包请求路径：/gWRGDVqZTd.php/ajax/lang
    var base = Config.moduleurl || '/gWRGDVqZTd.php';
    paths['lang'] = base + '/ajax/lang?callback=define&controllername=' + Config.controllername + '&lang=' + Config.language;
    paths['backend/'] = 'backend/';
    require.config({paths: paths});

    // 调试：记录基础路径与控制器动作
    try {
        console.log('[RequireBase] baseUrl:', requirejs.s.contexts._.config.baseUrl, 'cdnurl:', Config.site.cdnurl, 'controller:', Config.controllername, 'action:', Config.actionname, 'jsname:', Config.jsname);
    } catch (e) {}

    $(function () {

        require(['fast'], function (Fast) {
            console.log('[Module] fast loaded, exposing __ language fn');
            require(['backend', 'backend-init', 'addons'], function (Backend, undefined, Addons) {
                console.log('[Module] backend & init & addons loaded');
                // 顺序尝试加载控制器模块，避免单一路径失败
                var names = [];
                var jsname = Config.jsname || '';
                var ctl = Config.controllername || '';
                var prefix = 'backend/';
                function push(name){ if (name && names.indexOf(name) === -1) names.push(name); }
                // Prefer fully-qualified backend controller modules; avoid plain names to prevent 404s like /assets/js/index.js
                push(jsname);
                push(prefix + ctl);
                push(prefix + ctl.toLowerCase());
                push(prefix + (ctl.replace(/\\/g,'/').toLowerCase()));

                function tryLoad(index){
                    if (index >= names.length) {
                        var msg = '[Loader] All attempts failed for controller ' + ctl + ' (jsname=' + jsname + ')';
                        console.error(msg);
                        window.__RequireJSLastError = $.extend(window.__RequireJSLastError || {}, { message: msg, controller: ctl, jsname: jsname, time: Date.now(), attempts: names });
                        try { if (window.toastr) toastr.error(msg); } catch (e) {}
                        return;
                    }
                    var name = names[index];
                    console.log('[Loader] Trying module:', name, 'attempt', (index+1) + '/' + names.length);
                    require([name], function (Controller) {
                        console.log('[Loader] Module loaded:', name);
                        var action = Config.actionname || 'index';
                        try {
                            if (Controller && typeof Controller[action] === 'function') {
                                console.log('[Loader] Executing', action, 'on', name);
                                Controller[action]();
                            } else if (Controller && typeof Controller._empty === 'function') {
                                console.warn('[Loader] Action', action, 'not found, calling _empty on', name);
                                Controller._empty();
                            } else if (Controller && typeof Controller.index === 'function') {
                                console.warn('[Loader] Action', action, 'not found, fallback to index on', name);
                                Controller.index();
                            } else {
                                console.error('[Loader] Controller loaded but no executable action on', name);
                                tryLoad(index + 1);
                            }
                        } catch (ex) {
                            console.error('[Loader] Execution error on', name, ex);
                            tryLoad(index + 1);
                        }
                    }, function (e) {
                        console.warn('[Loader] Failed to load', name, e);
                        window.__RequireJSLastError = { message: 'Script error for ' + name, error: e, jsname: jsname, controller: ctl, time: Date.now(), requireModules: e && e.requireModules ? e.requireModules : undefined };
                        tryLoad(index + 1);
                    });
                }

                if (names.length) {
                    tryLoad(0);
                }
            });
        });
    });
});

// 调试：全局暴露检查
require(['table', 'form', 'fast', 'backend'], function (Table, Form, Fast, Backend) {
    try {
        window.Table = Table;
        window.Form = Form;
        window.Fast = Fast;
        window.Backend = Backend;
        console.log('[Global] Exposed Table/Form/Fast/Backend');
    } catch (e) {}
});
