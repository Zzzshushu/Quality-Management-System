<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useAuthStore } from '../store/auth';

const auth = useAuthStore();
const emit = defineEmits(['ready']);
const NAV_SCROLL_KEY = 'qms_nav_scroll_top';
const navScrollTop = ref(0);
let canPersistNavScroll = false;

const navOpen = ref(false);
const currentPage = getCurrentPages().at(-1);
const route = currentPage?.route;

function isCurrentMenu(item) {
  if (item.component !== route) return false;
  const query = (item.path || '').split('?')[1];
  return !query || query.split('&').every((param) => {
    const [key, value] = param.split('=');
    return String(currentPage?.options?.[key] ?? '') === decodeURIComponent(value || '');
  });
}
const isHome = route === 'pages/workbench/index';

const roots = computed(() => auth.menuItems);
const pageTitle = computed(() => {
  const pages = getCurrentPages();
  const current = pages[pages.length - 1];
  const options = current?.options || {};
  if (current?.route === 'pages/base/master-data/index') {
    const names = {
      supplier: '供应商管理',
      material: '物料管理',
      product: '产品管理',
      customer: '客户管理',
      process: '工序管理',
      defect: '不良代码管理'
    };
    return names[options.type] || '基础数据';
  }
  if (current?.route === 'pages/std/inspection-items/index') return '检验项目';
  if (current?.route === 'pages/std/sampling-plans/index') return '抽样方案';
  if (current?.route === 'pages/std/sip/index') return 'SIP 检验标准';
  if (current?.route === 'pages/iqc/lots/index') return 'IQC 来料批次';
  if (current?.route === 'pages/iqc/orders/index') return 'IQC 检验单';
  if (current?.route === 'pages/ipqc/index') return 'IPQC 过程检验';
  if (current?.route === 'pages/fqc/index') return 'FQC/OQC 成品检验';
  if (current?.route === 'pages/ncr/index') return '不合格与 MRB 处置';
  if (current?.route === 'pages/complaint/index') return '客诉与 8D/CAPA';
  if (current?.route === 'pages/lab/index') return '实验室测试与样品承认';
  if (current?.route === 'pages/document/index') return '体系文件与稽核';
  if (current?.route === 'pages/npi/index') return 'NPI 新产品导入';
  if (current?.route === 'pages/supplier-quality/index') return '供应商质量管理';
  if (current?.route === 'pages/quality-dashboard/index') return '品质数据看板';
  if (current?.route === 'pages/report/index') return '报表导出';
  if (current?.route === 'pages/system/users/index') return '用户管理';
  if (current?.route === 'pages/system/roles/index') return '角色权限';
  if (current?.route === 'pages/system/depts/index') return '部门管理';
  if (current?.route === 'pages/system/dicts/index') return '数据字典';
  if (current?.route === 'pages/system/code-rules/index') return '编码规则';
  if (current?.route === 'pages/system/logs/index') return '操作日志';
  if (current?.route === 'pages/system/files/index') return '附件管理';
  if (current?.route === 'pages/profile/index') return '账号安全';
  return '品质管理工作台';
});

function goMenu(item) {
  if (!item.component) return;
  saveNavScroll();
  const query = (item.path || '').split('?')[1];
  const url = `/${item.component}${query ? `?${query}` : ''}`;
  uni.navigateTo({ url });
}

function goHome() {
  saveNavScroll();
  uni.reLaunch({ url: '/pages/workbench/index' });
}

async function signOut() {
  await auth.logout();
  try {
    uni.removeStorageSync(NAV_SCROLL_KEY);
  } catch {
    // Ignore storage cleanup failures during logout.
  }
  uni.reLaunch({ url: '/pages/login/index' });
}

function saveNavScroll() {
  if (!canPersistNavScroll) return;
  try {
    uni.setStorageSync(NAV_SCROLL_KEY, navScrollTop.value);
  } catch {
    // Navigation must continue even when local storage is unavailable.
  }
}

function handleNavScroll(event) {
  if (!canPersistNavScroll) return;
  const nextTop = Number(event?.detail?.scrollTop ?? 0);
  navScrollTop.value = Number.isFinite(nextTop) ? Math.max(0, nextTop) : 0;
  saveNavScroll();
}

async function restoreNavScroll() {
  try {
    const savedTop = Number(uni.getStorageSync(NAV_SCROLL_KEY) || 0);
    await nextTick();
    navScrollTop.value = Number.isFinite(savedTop) ? Math.max(0, savedTop) : 0;
    await nextTick();
    canPersistNavScroll = true;
  } catch {
    canPersistNavScroll = true;
  }
}

onMounted(async () => {
  if (!auth.user && auth.token) {
    try {
      await auth.loadProfile();
    } catch {
      auth.clearSession();
      uni.reLaunch({ url: '/pages/login/index' });
      return;
    }
  }
  await restoreNavScroll();
  emit('ready');
});

onBeforeUnmount(saveNavScroll);
</script>

<template>
  <view class="shell workspace" :class="{ 'nav-open': navOpen }">
    <view class="sidebar">
      <view class="brand" @click="goHome">
        <view class="brand-mark">Q</view>
        <view>
          <view class="brand-title">品质管理</view>
          <view class="brand-sub">QUALITY SYSTEM</view>
        </view>
      </view>
      <scroll-view scroll-y class="nav-scroll" :scroll-top="navScrollTop" @scroll="handleNavScroll">
        <view class="nav-home" :class="{ selected: isHome }" @click="goHome">工作台</view>
        <view v-for="root in roots" :key="root.id" class="nav-group">
          <view class="nav-title">{{ root.perm_name }}</view>
          <view
            v-for="child in (root.children || []).filter((item) => Number(item.perm_type) === 1)"
            :key="child.id"
            class="nav-item" :class="{ selected: isCurrentMenu(child) }"
            @click="goMenu(child)"
            >{{ child.perm_name }}</view
          >
        </view>
      </scroll-view>
    </view>
    <view class="main">
      <view class="topbar">
        <view class="page-heading">
          <button class="nav-toggle" :aria-expanded="navOpen" @click="navOpen = !navOpen">菜单</button>
          <view class="page-title">{{ pageTitle }}</view>
        </view>
        <view class="top-actions">
          <view class="user-name">{{ auth.displayName }}</view>
          <view class="text-button" @click="uni.navigateTo({ url: '/pages/profile/index' })">账号安全</view>
          <view class="text-button danger-text" @click="signOut">退出</view>
        </view>
      </view>
      <scroll-view scroll-y class="content">
        <slot />
      </scroll-view>
    </view>
  </view>
</template>

<style scoped>
.shell {
  height: 100vh;
  min-height: 100vh;
  display: flex;
  background: var(--qms-bg);
  overflow: hidden;
}
.sidebar {
  width: 220px;
  height: 100vh;
  background: var(--qms-navy);
  color: #dce6f8;
  min-height: 0;
  display: flex;
  flex-direction: column;
  flex-shrink: 0;
  overflow: hidden;
}
.brand {
  padding: 22px 20px;
  display: flex;
  gap: 12px;
  align-items: center;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
}
.brand-mark {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: var(--qms-primary);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 20px;
  font-weight: 800;
  color: white;
}
.brand-title {
  font-size: 16px;
  font-weight: 700;
  color: #fff;
}
.brand-sub {
  font-size: 9px;
  letter-spacing: 1.2px;
  color: #7d8cae;
  margin-top: 3px;
}
.nav-scroll {
  flex: 1;
  height: 0;
  min-height: 0;
  padding: 12px;
  box-sizing: border-box;
}
.nav-home,
.nav-item {
  padding: 10px 12px;
  border-radius: 7px;
  cursor: pointer;
}
.nav-home:hover,
.nav-item:hover {
  background: rgba(39, 120, 242, 0.2);
  color: #fff;
}
.nav-title {
  padding: 16px 12px 7px;
  color: #7080a0;
  font-size: 11px;
  letter-spacing: 0.8px;
}
.nav-item {
  color: #d7e0ef;
  margin-bottom: 3px;
}
.main {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  height: 100vh;
  overflow: hidden;
}
.topbar {
  height: 66px;
  background: var(--qms-surface);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 24px;
  border-bottom: 1px solid var(--qms-border);
  flex-shrink: 0;
}
.page-title {
  font-size: 18px;
  font-weight: 700;
  color: var(--qms-heading);
}
.top-actions {
  display: flex;
  gap: 16px;
  align-items: center;
}
.user-name {
  color: #4c5b72;
}
.text-button {
  color: var(--qms-primary);
  cursor: pointer;
}
.danger-text {
  color: var(--qms-danger);
}
.content {
  flex: 1;
  min-height: 0;
  overflow: auto;
  padding: 22px;
  box-sizing: border-box;
}
@media (max-width: 820px) {
  .shell {
    display: block;
    height: auto;
    min-height: 100vh;
    overflow: visible;
  }
  .sidebar {
    width: 100%;
    height: auto;
    min-height: auto;
    overflow: visible;
  }
  .nav-scroll {
    height: 180px;
    max-height: 180px;
  }
  .main {
    height: auto;
    overflow: visible;
  }
  .content {
    min-height: auto;
    padding: 12px;
  }
  .topbar {
    padding: 0 14px;
  }
}
.nav-toggle {
  display: none;
}
.workspace {
  --qms-accent: var(--qms-primary);
  --qms-border: #dce5ef;
  --qms-ink: var(--qms-heading);
  --qms-muted: var(--qms-text-secondary);
  background: var(--qms-bg);
  color: var(--qms-ink);
}
.workspace .sidebar {
  width: 224px;
  height: 100vh;
  background: #fff;
  color: var(--qms-ink);
  border-right: 1px solid var(--qms-border);
}
.workspace .brand {
  border-bottom-color: var(--qms-border);
}
.workspace .brand-title,
.workspace .nav-item {
  color: var(--qms-ink);
}
.workspace .nav-title,
.workspace .brand-sub {
  color: var(--qms-muted);
}
.workspace .nav-home:hover,
.workspace .nav-item:hover,
.workspace .selected {
  background: #e8f1ff;
  color: var(--qms-accent);
}
.workspace .selected {
  box-shadow: inset 3px 0 var(--qms-accent);
  font-weight: 700;
}
.workspace .nav-scroll,
.workspace .content {
  min-height: 0;
}
.workspace .page-heading {
  display: flex;
  align-items: center;
  gap: 8px;
}
@media (max-width: 820px) {
  .workspace .sidebar {
    display: none;
    width: 100%;
    height: auto;
    border-right: 0;
  }
  .workspace.nav-open .sidebar {
    display: flex;
  }
  .workspace .nav-toggle {
    display: block;
    margin: 0;
    padding: 6px 8px;
    line-height: 1.4;
    font-size: 13px;
    color: var(--qms-accent);
    background: #e8f1ff;
  }
  .workspace .topbar {
    min-height: 56px;
    height: auto;
    padding-block: 8px;
    gap: 8px;
    flex-wrap: wrap;
  }
  .workspace .page-title {
    font-size: 15px;
  }
  .workspace .top-actions {
    gap: 10px;
    font-size: 12px;
  }
}
</style>
