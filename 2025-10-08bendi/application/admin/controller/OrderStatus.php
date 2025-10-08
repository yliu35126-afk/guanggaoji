<?php

namespace app\admin\controller;

// 兼容大小写差异：当 URL 使用 /Orderstatus 访问时，映射到现有的 OrderStatus 控制器
class Orderstatus extends OrderStatus
{
}