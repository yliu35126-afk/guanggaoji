// 页面专用脚本：读取模板传入的权限标记并暴露给全局
(function () {
  var el = document.getElementById('profitconfig-page-data');
  var isAdmin = (el && el.dataset && el.dataset.isAdmin === '1');
  // 与原页面保持一致：使用字符串 'true'/'false'
  window.isAdmin = isAdmin ? 'true' : 'false';
})();