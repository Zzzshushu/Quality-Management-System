# 前端公共能力说明

## 路由守卫

`src/utils/route-guard.js` 在 `main.js` 初始化时安装 `navigateTo`、`redirectTo`、`reLaunch` 拦截器：

- 未登录访问非登录页会跳转到 `/pages/login/index`。
- 无菜单权限访问业务页会跳转回工作台并提示“无菜单权限”。
- 页面权限优先按用户菜单 `component` 判断，兼容旧的按模块前缀权限码判断。

## 字典缓存

`src/store/dictionaries.js` 提供全局字典缓存：

```js
const dictionaries = useDictionaryStore();
const options = await dictionaries.load("inspection_type");
```

- 优先读取内存缓存，其次读取本地存储，最后请求 `/api/dict/item/list`。
- 字典管理页保存、删除字典类型或字典项时会调用 `dictionaries.invalidate()` 刷新缓存。

## request.js 统一能力

`src/utils/request.js` 统一支持：

- GET 请求默认失败重试 1 次，可通过 `retry`、`retryDelay` 覆盖。
- `loading: true` 开启统一加载遮罩，支持并发计数。
- 非 `silent` 请求失败时统一 `uni.showToast`。
- 业务码 `401` 统一清理登录态并跳转登录页。

## 通用组件

`src/components` 新增：

- `QmsSearchBar.vue`：搜索栏。
- `QmsToolbar.vue`：工具栏。
- `QmsTable.vue`：表格容器。
- `QmsPagination.vue`：分页。
- `QmsFormModal.vue`：表单弹层。
- `QmsFileUpload.vue`：文件上传。
- `QmsPicker.vue`：跨端选择器。
- `QmsChart.vue`：轻量柱状图。

现有页面可逐步替换为这些公共组件，以减少重复实现。
