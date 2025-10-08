借鉴脚本集合（来源：backend\2025-10-08\scripts）
用途：权限/菜单/入口快速修复。注意仅在开发环境执行，生产需先备份数据库。

使用建议（在 backend 根目录执行）：
1. php scripts\borrowed_from_backup\grant_admin_access.php
2. php scripts\borrowed_from_backup\restore_admin_wildcard.php
3. php scripts\borrowed_from_backup\restore_auth_rule.php
4. php scripts\borrowed_from_backup\set_allowed_menus.php
5. php scripts\borrowed_from_backup\arrange_menu_order_and_titles.php
6. php think clear

验证入口：
- http://127.0.0.1:8000/gWRGDVqZTd.php/auth/group/index
- http://127.0.0.1:8000/gWRGDVqZTd.php/general/profile
- http://127.0.0.1:8000/gWRGDVqZTd.php/prize/index

注意事项：
- 切勿修改备份目录（backend\2025-10-08）
- 每次脚本执行后均运行：php think clear
- 如仅需查看 SQL 影响，先打开脚本阅读后再执行
