<?php if (!defined('THINK_PATH')) exit(); /*a:4:{s:81:"F:\fuwuqi09-26\extracted\public/../application/admin\view\profitrecord\index.html";i:1758952325;s:67:"F:\fuwuqi09-26\extracted\application\admin\view\layout\default.html";i:1758986729;s:64:"F:\fuwuqi09-26\extracted\application\admin\view\common\meta.html";i:1746006159;s:66:"F:\fuwuqi09-26\extracted\application\admin\view\common\script.html";i:1758976796;}*/ ?>
<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
<title><?php echo (isset($title) && ($title !== '')?$title:''); ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
<meta name="renderer" content="webkit">
<meta name="referrer" content="never">
<meta name="robots" content="noindex, nofollow">

<link rel="shortcut icon" href="/assets/img/favicon.ico" />
<!-- Loading Bootstrap -->
<link href="/assets/css/backend<?php echo \think\Config::get('app_debug')?'':'.min'; ?>.css?v=<?php echo htmlentities(\think\Config::get('site.version') ?? ''); ?>" rel="stylesheet">

<?php if(\think\Config::get('fastadmin.adminskin')): ?>
<link href="/assets/css/skins/<?php echo htmlentities(\think\Config::get('fastadmin.adminskin') ?? ''); ?>.css?v=<?php echo htmlentities(\think\Config::get('site.version') ?? ''); ?>" rel="stylesheet">
<?php endif; ?>

<!-- HTML5 shim, for IE6-8 support of HTML5 elements. All other JS at the end of file. -->
<!--[if lt IE 9]>
  <script src="/assets/js/html5shiv.js"></script>
  <script src="/assets/js/respond.min.js"></script>
<![endif]-->
<script type="text/javascript">
    var require = {
        config:  <?php echo json_encode($config ?? ''); ?>
    };
</script>

    </head>

    <body class="inside-header inside-aside <?php echo defined('IS_DIALOG') && IS_DIALOG ? 'is-dialog' : ''; ?>">
        <div id="main" role="main">
            <div class="tab-content tab-addtabs">
                <div id="content">
                    <div class="row">
                        <div class="col-xs-12 col-sm-12 col-md-12 col-lg-12">
                            <section class="content-header hide">
                                <h1>
                                    <?php echo __('Dashboard'); ?>
                                    <small><?php echo __('Control panel'); ?></small>
                                </h1>
                            </section>
                            <?php if(!IS_DIALOG && !\think\Config::get('fastadmin.multiplenav') && \think\Config::get('fastadmin.breadcrumb')): ?>
                            <!-- RIBBON -->
                            <div id="ribbon">
                                <ol class="breadcrumb pull-left">
                                    <?php if($auth->check('dashboard')): ?>
                                    <li><a href="dashboard" class="addtabsit"><i class="fa fa-dashboard"></i> <?php echo __('Dashboard'); ?></a></li>
                                    <?php endif; ?>
                                </ol>
                                <ol class="breadcrumb pull-right">
                                    <?php foreach($breadcrumb as $vo): ?>
                                    <li><a href="javascript:;" data-url="<?php echo htmlentities($vo['url'] ?? ''); ?>"><?php echo htmlentities($vo['title'] ?? ''); ?></a></li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>
                            <!-- END RIBBON -->
                            <?php endif; ?>
                            <div class="content">
                                <div class="panel panel-default panel-intro">
    <div class="panel-heading">
        <ul class="nav nav-tabs">
            <li class="active"><a href="#one" data-toggle="tab"><?php echo __('分润记录'); ?></a></li>
            <li><a href="#two" data-toggle="tab"><?php echo __('统计分析'); ?></a></li>
        </ul>
    </div>
    <div class="panel-body">
        <div class="tab-content">
            <div class="tab-pane fade active in" id="one">
                <div id="myTabContent" class="tab-content">
                    <div class="widget-body no-padding">
                        <div id="toolbar" class="toolbar">
                            <a class="btn btn-primary btn-refresh" title="<?php echo __('Refresh'); ?>" ><i class="fa fa-refresh"></i> </a>
                            <a class="btn btn-success btn-export btn-disabled disabled" title="<?php echo __('导出'); ?>" ><i class="fa fa-download"></i> <?php echo __('导出'); ?></a>
                            <a class="btn btn-warning btn-batch-audit btn-disabled disabled" title="<?php echo __('批量审核'); ?>" ><i class="fa fa-check"></i> <?php echo __('批量审核'); ?></a>
                            <a class="btn btn-info btn-batch-pay btn-disabled disabled" title="<?php echo __('批量支付'); ?>" ><i class="fa fa-money"></i> <?php echo __('批量支付'); ?></a>
                            <a class="btn btn-warning btn-magic btn-xs" href="javascript:;" onclick="Fast.api.open('profitrecord/validateRecord','数据验证',{area:['800px','600px']})"><i class="fa fa-check-circle"></i> 数据验证</a>
                            <a class="btn btn-danger btn-del btn-disabled disabled" title="<?php echo __('Delete'); ?>" ><i class="fa fa-trash"></i> <?php echo __('Delete'); ?></a>
                        </div>
                        <table id="table" class="table table-striped table-bordered table-hover table-nowrap"
                               data-operate-detail="true"
                               data-operate-del="true"
                               width="100%">
                        </table>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="two">
                <div class="row">
                    <div class="col-md-12">
                        <form class="form-inline" role="form">
                            <div class="form-group">
                                <label>开始日期：</label>
                                <input type="date" id="start_date" class="form-control" />
                            </div>
                            <div class="form-group">
                                <label>结束日期：</label>
                                <input type="date" id="end_date" class="form-control" />
                            </div>
                            <div class="form-group">
                                <label>角色：</label>
                                <select id="role_filter" class="form-control">
                                    <option value="">全部角色</option>
                                    <option value="省代理">省代理</option>
                                    <option value="市代理">市代理</option>
                                    <option value="区县代理">区县代理</option>
                                    <option value="设备购买者">设备购买者</option>
                                    <option value="设备铺设者">设备铺设者</option>
                                    <option value="实体商家">实体商家</option>
                                    <option value="奖品供应商">奖品供应商</option>
                                </select>
                            </div>
                            <button type="button" id="btn-statistics" class="btn btn-primary">查询统计</button>
                        </form>
                    </div>
                </div>
                <div class="row" style="margin-top: 20px;">
                    <div class="col-md-12">
                        <div id="statistics-result" style="display:none;">
                            <div class="alert alert-info">
                                <strong>总分润金额：</strong><span id="total-amount">0</span> 元
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <h4>按角色统计</h4>
                                    <div id="role-stats"></div>
                                </div>
                                <div class="col-md-6">
                                    <h4>分润用户排行榜（前10名）</h4>
                                    <div id="user-stats"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script src="/assets/js/require.min.js" data-main="/assets/js/require-backend.js?v=<?php echo htmlentities($site['version'] ?? ''); ?>"></script>
        
    </body>
</html>
