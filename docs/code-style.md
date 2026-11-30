# 代码风格与提交前检查

本项目按需求文档第 10.4 节执行代码规范：

- 后端：PSR-12
- 前端：ESLint + Prettier
- Git：提交前执行本地钩子校验

## 一次性配置

```bash
git config core.hooksPath .githooks
```

如果 Git 提交时无法找到 `php` 或 `npm`，先把下列工具目录加入 PATH：

```powershell
$env:PATH = "C:\Users\ZhaoPin\Documents\Codex\tools\php-8.0.30;C:\Users\ZhaoPin\Documents\Codex\tools\node-v20.20.2-win-x64;$env:PATH"
```

也可以由 hook 自动探测上述固定路径。

## 后端

安装 phpcs：

```bash
cd backend
composer require --dev squizlabs/php_codesniffer
```

检查：

```bash
composer lint
php tools/psr12-check.php
```

## 前端

安装依赖：

```bash
cd frontend
npm install
```

检查与格式化：

```bash
npm run lint
npm run lint:fix
npm run format:check
npm run format
```

## 当前说明

为避免历史代码一次性大范围格式化，pre-commit 只在工具已安装时执行对应检查；未安装工具时会跳过，但配置文件已纳入版本库。
