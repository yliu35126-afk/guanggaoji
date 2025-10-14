# Docker 环境安装指南

## 1. 安装 Docker Desktop

### Windows 系统安装步骤：

1. **下载 Docker Desktop**
   - 访问官网：https://www.docker.com/products/docker-desktop/
   - 下载 Windows 版本的 Docker Desktop

2. **系统要求**
   - Windows 10 64-bit: Pro, Enterprise, or Education (Build 16299 或更高版本)
   - 或 Windows 11 64-bit
   - 启用 WSL 2 功能
   - 启用虚拟化功能

3. **安装步骤**
   - 运行下载的安装程序
   - 按照安装向导完成安装
   - 重启计算机

4. **启动 Docker Desktop**
   - 从开始菜单启动 Docker Desktop
   - 等待 Docker 引擎启动完成

## 2. 验证安装

打开 PowerShell 或命令提示符，运行以下命令：

```bash
docker --version
docker-compose --version
```

如果显示版本信息，说明安装成功。

## 3. 启动项目

安装完成后，在项目目录运行：

```bash
# 方式1：使用批处理脚本
.\docker-start.bat

# 方式2：手动启动
docker-compose up -d --build
```

## 4. 访问地址

启动成功后，可以通过以下地址访问：

- **前台网站**: http://localhost
- **后台管理**: http://localhost/gWRGDVqZTd.php
- **数据库管理**: http://localhost:8080 (phpMyAdmin)
- **WebSocket**: ws://localhost:2346

## 5. 数据库连接信息

- **主机**: localhost:3306
- **数据库**: 202510042239
- **用户名**: 202510042239
- **密码**: 202510042239

## 6. 常用命令

```bash
# 启动服务
docker-compose up -d

# 停止服务
docker-compose down

# 查看服务状态
docker-compose ps

# 查看日志
docker-compose logs

# 重新构建并启动
docker-compose up -d --build

# 进入容器
docker exec -it fastadmin_php bash
docker exec -it fastadmin_mysql mysql -u root -p
```

## 7. 故障排除

### 常见问题：

1. **Docker Desktop 启动失败**
   - 确保已启用 WSL 2
   - 确保已启用虚拟化功能
   - 重启计算机

2. **端口冲突**
   - 检查 80、3306、6379、8080 端口是否被占用
   - 修改 docker-compose.yml 中的端口映射

3. **权限问题**
   - 以管理员身份运行 PowerShell
   - 确保 Docker Desktop 有足够权限

4. **网络问题**
   - 检查防火墙设置
   - 确保 Docker 网络正常

## 8. 性能优化

1. **分配更多资源**
   - 在 Docker Desktop 设置中增加 CPU 和内存分配

2. **启用文件共享优化**
   - 在 Docker Desktop 设置中启用文件共享优化

3. **使用 WSL 2 后端**
   - 确保使用 WSL 2 作为 Docker 后端

## 9. 开发建议

1. **数据持久化**
   - 数据库数据存储在 Docker 卷中，删除容器不会丢失数据

2. **代码同步**
   - 代码文件通过卷挂载，修改代码会实时同步到容器

3. **日志查看**
   - 使用 `docker-compose logs -f` 实时查看日志

4. **调试模式**
   - 修改 .env 文件中的 debug = 1 启用调试模式