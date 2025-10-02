<?php if (!defined('THINK_PATH')) exit(); /*a:4:{s:78:"F:\fuwuqi09-26\extracted\public/../application/admin\view\dashboard\index.html";i:1759348036;s:67:"F:\fuwuqi09-26\extracted\application\admin\view\layout\default.html";i:1758986729;s:64:"F:\fuwuqi09-26\extracted\application\admin\view\common\meta.html";i:1746006159;s:66:"F:\fuwuqi09-26\extracted\application\admin\view\common\script.html";i:1758976796;}*/ ?>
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
                                <div class="panel panel-default">
    <div class="panel-heading">
        <h3 class="panel-title">数据看板</h3>
    </div>
    <div class="panel-body">
        <div class="row">
            <div class="col-md-3">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">设备总数</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($summary['total_devices']) && ($summary['total_devices'] !== '')?$summary['total_devices']:0); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">今日订单</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($summary['orders_today']) && ($summary['orders_today'] !== '')?$summary['orders_today']:0); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">今日流水(已支付)</div>
                    <div style="font-size: 24px; font-weight: bold;">¥<?php echo (isset($summary['paid_amount_today']) && ($summary['paid_amount_today'] !== '')?$summary['paid_amount_today']:0); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">启用奖品数</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($summary['enabled_prizes']) && ($summary['enabled_prizes'] !== '')?$summary['enabled_prizes']:0); ?></div>
                </div>
            </div>
        </div>

        <?php if($isMerchant || $isAdmin): ?>
        <hr>
        <h4>商家概览</h4>
        <div class="row">
            <div class="col-md-4">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">我的设备</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($merchant['device_count']) && ($merchant['device_count'] !== '')?$merchant['device_count']:0); ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">今日订单</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($merchant['orders_today']) && ($merchant['orders_today'] !== '')?$merchant['orders_today']:0); ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">今日流水(已支付)</div>
                    <div style="font-size: 24px; font-weight: bold;">¥<?php echo (isset($merchant['paid_amount_today']) && ($merchant['paid_amount_today'] !== '')?$merchant['paid_amount_today']:0); ?></div>
                </div>
            </div>
        </div>
        <?php endif; if($isSupplier || $isAdmin): ?>
        <hr>
        <h4>供应商概览</h4>
        <div class="row">
            <div class="col-md-4">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">我的产品</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($supplier['prize_count']) && ($supplier['prize_count'] !== '')?$supplier['prize_count']:0); ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">启用产品</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($supplier['enabled_prize_count']) && ($supplier['enabled_prize_count'] !== '')?$supplier['enabled_prize_count']:0); ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">绑定设备数</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($supplier['bound_device_count']) && ($supplier['bound_device_count'] !== '')?$supplier['bound_device_count']:0); ?></div>
                </div>
            </div>
        </div>
        <?php endif; if($isAgent || $isAdmin): ?>
        <hr>
        <h4>代理概览</h4>
        <div class="row">
            <div class="col-md-6">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">管理设备数</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($agent['device_count']) && ($agent['device_count'] !== '')?$agent['device_count']:0); ?></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">今日流水(辖区)</div>
                    <div style="font-size: 24px; font-weight: bold;">¥<?php echo (isset($agent['paid_amount_today']) && ($agent['paid_amount_today'] !== '')?$agent['paid_amount_today']:0); ?></div>
                </div>
            </div>
        </div>
        <?php endif; if($isAdmin): ?>
        <hr>
        <h4>设备购买者 / 铺设者</h4>
        <div class="row">
            <div class="col-md-6">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">我购买的设备</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($buyer['device_count']) && ($buyer['device_count'] !== '')?$buyer['device_count']:0); ?></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="well text-center">
                    <div style="font-size: 14px; color: #888;">我铺设的设备</div>
                    <div style="font-size: 24px; font-weight: bold;"><?php echo (isset($deployer['device_count']) && ($deployer['device_count'] !== '')?$deployer['device_count']:0); ?></div>
                </div>
            </div>
        </div>
        <?php endif; ?>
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
