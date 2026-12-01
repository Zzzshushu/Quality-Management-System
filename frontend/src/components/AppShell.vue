<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useAuthStore } from '../store/auth';
import { workspaceGroups, workspaceUrl } from '../utils/workspace-navigation';
// #ifdef H5
import { sidebarEntries } from '../utils/workspace-navigation';
// #endif

const auth = useAuthStore();
const props = defineProps({ activeTab: { type: String, default: '' } });
const emit = defineEmits(['ready']);
const navOpen = ref(false);
const openGroup = ref('');
const currentPage = getCurrentPages().at(-1);
const route = currentPage?.route;
const isHome = route === 'pages/workbench/index';

const groups = computed(() => {
  const ready = workspaceGroups(auth.menuItems, auth.permissions);
  // #ifdef H5
  return ready.map((group) => ({ ...group, entries: sidebarEntries(group) }));
  // #endif
  // #ifndef H5
  return ready;
  // #endif
});
const currentNavigation = computed(() => {
  const options = { ...currentPage?.options };
  if (props.activeTab) options.tab = props.activeTab;
  if (route === 'pages/base/master-data/index' && !options.type) options.type = 'supplier';
  const routeEntries = groups.value.flatMap((group) =>
    group.entries.flatMap((menu) =>
      (menu.tabs || [menu]).filter((entry) => entry.component === route).map((entry) => ({ group, menu, entry }))
    )
  );
  return routeEntries.find(({ entry }) =>
    Object.entries(entry.params).every(([name, value]) => String(options[name] ?? '') === value)
  ) || routeEntries.find(({ menu }) => !menu.tabs);
});
const currentGroup = computed(() => currentNavigation.value?.group);
const currentMenu = computed(() => currentNavigation.value?.menu);
const currentEntry = computed(() => currentNavigation.value?.entry);
const pageTitle = computed(() =>
  currentEntry.value?.label || (route === 'pages/profile/index' ? '账号安全' : '品质管理工作台')
);
watch(currentGroup, (group) => {
  if (group) openGroup.value = group.key;
}, { immediate: true });

function toggleGroup(key) {
  openGroup.value = openGroup.value === key ? '' : key;
}

function goMenu(item) {
  navOpen.value = false;
  const url = workspaceUrl(item);
  if (isHome || getCurrentPages().length === 1) {
    uni.navigateTo({ url });
  } else {
    uni.redirectTo({ url });
  }
}

function goHome() {
  navOpen.value = false;
  if (!isHome) uni.reLaunch({ url: '/pages/workbench/index' });
}

async function signOut() {
  await auth.logout();
  uni.reLaunch({ url: '/pages/login/index' });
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
  emit('ready');
});
</script>

<template>
  <view class="shell workspace" :class="{ 'nav-open': navOpen }">
    <view class="sidebar">
      <button class="brand" @click="goHome">
        <view class="brand-mark" aria-hidden="true">Q</view>
        <text class="brand-title">品质管理</text>
      </button>
      <scroll-view scroll-y class="nav-scroll" role="navigation" aria-label="主导航">
        <button class="nav-home nav-control" :class="{ 'nav-selected': isHome }" :aria-current="isHome ? 'page' : undefined" @click="goHome">
          工作台
        </button>
        <view v-for="group in groups" :key="group.key" class="nav-group">
          <button
            class="nav-group-toggle nav-control"
            :class="{ 'nav-current-group': currentGroup?.key === group.key }"
            :aria-expanded="openGroup === group.key"
            :aria-controls="'nav-' + group.key"
            @click="toggleGroup(group.key)"
          >
            <text>{{ group.label }}</text>
            <text aria-hidden="true" class="nav-chevron" :class="{ 'nav-chevron-open': openGroup === group.key }"></text>
          </button>
          <view v-show="openGroup === group.key" :id="'nav-' + group.key" class="nav-children">
            <button
              v-for="item in group.entries"
              :key="item.key"
              class="nav-item nav-control"
              :class="{ 'nav-selected': currentMenu?.key === item.key }"
              :aria-current="currentMenu?.key === item.key ? 'page' : undefined"
              @click="goMenu(item)"
            >
              {{ item.label }}
            </button>
          </view>
        </view>
      </scroll-view>
    </view>
    <view class="main">
      <view class="topbar">
        <view class="page-heading">
          <button class="nav-toggle" :aria-expanded="navOpen" @click="navOpen = !navOpen">{{ navOpen ? '收起菜单' : '菜单' }}</button>
          <view>
            <view v-if="currentGroup" class="page-section">{{ currentGroup.label }}</view>
            <view class="page-title">{{ pageTitle }}</view>
          </view>
        </view>
        <view class="top-actions">
          <view class="user-name">{{ auth.displayName }}</view>
          <view class="text-button" @click="uni.navigateTo({ url: '/pages/profile/index' })">账号安全</view>
          <view class="text-button danger-text" @click="signOut">退出</view>
        </view>
      </view>
      <scroll-view scroll-y class="content">
        <view v-if="currentMenu?.tabs?.length > 1 && !currentMenu.pageOwnsTabs" class="settings-tabs" role="navigation" :aria-label="currentMenu.label">
          <button
            v-for="tab in currentMenu.tabs"
            :key="tab.key"
            class="settings-tab"
            :class="{ 'settings-tab-current': currentEntry?.key === tab.key }"
            :aria-current="currentEntry?.key === tab.key ? 'page' : undefined"
            @click="currentEntry?.key !== tab.key && goMenu(tab)"
          >
            {{ tab.tabLabel }}
          </button>
        </view>
        <slot />
      </scroll-view>
    </view>
  </view>
</template>

<style scoped>
.shell {
  --qms-accent: var(--qms-primary);
  --qms-ink: var(--qms-heading);
  --qms-muted: var(--qms-text-secondary);
  display: flex;
  height: 100vh;
  min-height: 100vh;
  overflow: hidden;
  background: var(--qms-bg);
  color: var(--qms-ink);
}
.sidebar {
  display: flex;
  width: 218px;
  min-height: 0;
  flex: 0 0 auto;
  flex-direction: column;
  background: var(--qms-surface);
  border-right: 1px solid var(--qms-border);
}
.brand {
  display: flex;
  align-items: center;
  gap: 11px;
  width: 100%;
  min-height: 65px;
  padding: 12px 18px;
  margin: 0;
  border-radius: 0;
  border-bottom: 1px solid var(--qms-border);
  background: transparent;
  text-align: left;
}
.brand-mark {
  display: grid;
  width: 34px;
  height: 34px;
  place-items: center;
  border-radius: 9px;
  color: white;
  background: var(--qms-primary);
  font-size: 20px;
  font-weight: 800;
  line-height: 1;
}
.brand-title {
  color: var(--qms-heading);
  font-size: 16px;
  font-weight: 700;
}
.nav-scroll {
  flex: 1;
  height: 0;
  min-height: 0;
  padding: 14px 12px;
}
.nav-control {
  width: 100%;
  min-height: 40px;
  padding: 8px 10px;
  margin: 0;
  color: var(--qms-heading);
  background: transparent;
  font-size: 14px;
  line-height: 1.35;
  text-align: left;
}
.nav-control::after,
.brand::after,
.nav-toggle::after {
  border: 0;
}
.nav-control:hover {
  background: var(--qms-surface-muted);
}
.nav-control:focus-visible,
.nav-toggle:focus-visible {
  outline: 2px solid var(--qms-primary);
  outline-offset: -2px;
}
.nav-home {
  margin-bottom: 9px;
}
.nav-group {
  margin-bottom: 4px;
}
.nav-group-toggle {
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.nav-current-group {
  color: var(--qms-primary);
}
.nav-chevron {
  width: 7px;
  height: 7px;
  margin-right: 3px;
  border-right: 1.5px solid currentColor;
  border-bottom: 1.5px solid currentColor;
  transform: rotate(45deg);
}
.nav-chevron-open {
  transform: rotate(225deg);
}
.nav-children {
  margin: 3px 0 5px 12px;
  padding-left: 7px;
  border-left: 1px solid var(--qms-border);
}
.nav-item {
  min-height: 34px;
  color: var(--qms-text-secondary);
  font-size: 13px;
  font-weight: 500;
}
.nav-control.nav-selected {
  color: var(--qms-primary-hover);
  background: var(--qms-primary-soft);
  box-shadow: inset 3px 0 var(--qms-primary);
  font-weight: 700;
}
.main {
  display: flex;
  min-width: 0;
  min-height: 0;
  flex: 1;
  flex-direction: column;
  overflow: hidden;
}
.topbar {
  display: flex;
  min-height: 65px;
  flex-shrink: 0;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 7px 24px;
  border-bottom: 1px solid var(--qms-border);
  background: var(--qms-surface);
}
.page-heading,
.top-actions {
  display: flex;
  align-items: center;
  gap: 16px;
}
.page-section {
  color: var(--qms-text-secondary);
  font-size: 11px;
}
.page-title {
  color: var(--qms-heading);
  font-size: 17px;
  font-weight: 700;
}
.user-name {
  color: var(--qms-text-secondary);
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
}
.settings-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 14px;
}
.settings-tab {
  margin: 0;
  padding: 8px 14px;
  border: 1px solid var(--qms-border);
  border-radius: 8px;
  background: var(--qms-surface);
  color: var(--qms-text-secondary);
  font-size: 13px;
  line-height: 1.4;
}
.settings-tab::after {
  border: 0;
}
.settings-tab:hover {
  background: var(--qms-primary-soft);
  color: var(--qms-primary-hover);
}
.settings-tab.settings-tab-current {
  border-color: var(--qms-primary);
  background: var(--qms-primary);
  color: #fff;
}
.nav-toggle {
  display: none;
}
/* #ifdef H5 */
.sidebar {
  --sidebar-line: #40545b;
  --sidebar-ink: #e4eded;
  --sidebar-active: #83c3b7;
  background: #20343b;
  border-right-color: var(--sidebar-line);
}
.brand {
  border-bottom-color: var(--sidebar-line);
}
.brand-mark {
  border: 1px solid #6b9996;
  border-radius: 3px;
  background: transparent;
  color: #ddf3ee;
  font-family: Consolas, monospace;
}
.brand-title,
.nav-control {
  color: var(--sidebar-ink);
}
.nav-control {
  border-radius: 3px;
}
.nav-control:hover {
  background: #293f46;
}
.nav-control:focus-visible {
  outline-color: var(--sidebar-active);
}
.nav-current-group {
  color: #b9e6de;
}
.nav-children {
  border-left-color: var(--sidebar-line);
}
.nav-control.nav-selected {
  color: white;
  background: #314d54;
  box-shadow: inset 3px 0 var(--sidebar-active);
}
.shell .settings-tab {
  border: 0;
  border-bottom: 2px solid transparent;
  border-radius: 0;
  background: transparent;
}
.shell .settings-tab.settings-tab-current {
  border-bottom-color: var(--qms-primary);
  background: transparent;
  color: var(--qms-primary);
}
/* #endif */
@media (max-width: 820px) {
  .sidebar {
    display: none;
  }
  .shell.nav-open .sidebar {
    position: fixed;
    z-index: 25;
    top: 56px;
    bottom: 0;
    left: 0;
    display: flex;
    width: min(250px, 80vw);
    box-shadow: 0 14px 30px rgb(20 42 82 / 16%);
  }
  .sidebar .brand {
    min-height: 49px;
  }
  .nav-toggle {
    display: block;
    margin: 0;
    padding: 6px 9px;
    background: var(--qms-primary-soft);
    color: var(--qms-primary-hover);
    font-size: 13px;
    line-height: 1.4;
    white-space: nowrap;
  }
  .topbar {
    min-height: 56px;
    padding: 8px 12px;
  }
  .page-heading,
  .top-actions {
    gap: 8px;
  }
  .top-actions {
    flex-wrap: wrap;
    justify-content: flex-end;
    font-size: 12px;
  }
  .user-name {
    display: none;
  }
  .page-title {
    font-size: 15px;
  }
  .content {
    padding: 12px;
  }
}
</style>
