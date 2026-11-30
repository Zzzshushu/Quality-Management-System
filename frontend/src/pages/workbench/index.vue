<script setup>
import { computed } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const groups = computed(() =>
  auth.menuItems
    .map((root) => ({
      ...root,
      entries: (root.children || []).filter((item) => Number(item.perm_type) === 1 && item.component)
    }))
    .filter((root) => root.entries.length)
);

function open(item) {
  const query = (item.path || '').split('?')[1];
  uni.navigateTo({ url: `/${item.component}${query ? `?${query}` : ''}` });
}
</script>

<template>
  <AppShell workspace-layout>
    <view class="hero">
      <view>
        <view class="hero-title">品质工作台</view>
        <view class="hero-sub">按业务模块进入日常品质工作</view>
      </view>
      <view class="hero-stat">
        <view class="hero-number">{{ auth.permissions.length }}</view>
        <view class="hero-label">已授权权限点</view>
      </view>
    </view>
    <view v-if="groups.length">
      <view v-for="group in groups" :key="group.id" class="entry-group">
        <view class="group-title">{{ group.perm_name }}</view>
        <view class="card-grid">
          <button v-for="item in group.entries" :key="item.id" class="entry-card" @click="open(item)">
            <text>{{ item.perm_name }}</text>
            <text aria-hidden="true" class="entry-arrow">→</text>
          </button>
        </view>
      </view>
    </view>
    <view v-else class="page-card">
      <view class="muted">当前账号暂时没有可访问的菜单，请联系系统管理员分配权限。</view>
    </view>
  </AppShell>
</template>

<style scoped>
.hero {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: clamp(16px, 3vw, 30px);
  border: 1px solid #244e88;
  border-radius: 14px;
  color: #fff;
  background:
    radial-gradient(ellipse at 86% 0%, #377ed177, transparent 52%),
    linear-gradient(110deg, #102849, #195baa);
  box-shadow: 0 8px 20px rgb(17 48 90 / 15%);
}
.hero-title {
  font-size: clamp(22px, 3vw, 30px);
  font-weight: 750;
}
.hero-sub,
.hero-label {
  margin-top: 6px;
  color: #d9e9ff;
}
.hero-stat {
  flex-shrink: 0;
  text-align: right;
}
.hero-number {
  color: #fff;
  font-size: 30px;
  font-weight: 750;
  font-variant-numeric: tabular-nums;
}
.hero-label {
  font-size: 12px;
}
.entry-group {
  --entry-accent: #2063bc;
  --entry-tint: #eef5ff;
  margin-top: 22px;
}
.group-title {
  border-inline-start: 3px solid var(--entry-accent);
  padding-inline-start: 8px;
  font-size: 15px;
  margin-bottom: 10px;
  font-weight: 700;
}
.card-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 210px), 1fr));
  gap: 10px;
}
.entry-card {
  display: flex;
  width: 100%;
  margin: 0;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 13px 14px;
  color: var(--qms-ink);
  background: #fff;
  box-shadow: 0 2px 6px rgb(23 51 82 / 6%);
  border: 1px solid var(--qms-border);
  border-radius: 9px;
  font-size: 14px;
  line-height: 1.5;
  font-weight: 600;
  text-align: left;
}
.entry-card::after {
  border: 0;
}
.entry-card:hover,
.entry-card:focus-visible {
  border-color: var(--entry-accent);
  background: var(--entry-tint);
}
.entry-arrow {
  color: var(--entry-accent);
}
.page-card {
  margin-top: 16px;
}
</style>
