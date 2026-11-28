<script setup>
import { computed } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const cards = computed(() => {
  const items = [];
  for (const root of auth.menuItems) {
    for (const child of root.children || []) {
      if (Number(child.perm_type) === 1) items.push(child);
    }
  }
  return items.slice(0, 8);
});

function open(item) {
  const query = (item.path || '').split('?')[1];
  uni.navigateTo({ url: `/${item.component}${query ? `?${query}` : ''}` });
}
</script>

<template>
  <AppShell>
    <view class="hero">
      <view>
        <view class="eyebrow">QMS OPERATIONS</view>
        <view class="hero-title">品质工作台</view>
        <view class="hero-sub">检验标准、基础数据与系统权限的统一工作入口</view>
      </view>
      <view class="hero-stat">
        <view class="hero-number">{{ auth.permissions.length }}</view>
        <view class="hero-label">已授权权限点</view>
      </view>
    </view>
    <view v-if="cards.length" class="card-grid">
      <view v-for="item in cards" :key="item.id" class="entry-card" @click="open(item)">
        <view class="entry-dot"></view>
        <view class="entry-name">{{ item.perm_name }}</view>
        <view class="entry-desc">{{ item.path || '业务功能入口' }}</view>
      </view>
    </view>
    <view v-else class="page-card">
      <view class="muted">当前账号暂时没有可访问的菜单，请联系系统管理员分配权限。</view>
    </view>
  </AppShell>
</template>

<style scoped>
.hero {
  border-radius: 16px;
  padding: 26px;
  background: linear-gradient(120deg, #112544, #1b5fbe);
  color: white;
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}
.eyebrow {
  font-size: 11px;
  letter-spacing: 1.6px;
  color: #9ec1f4;
}
.hero-title {
  font-size: 27px;
  font-weight: 750;
  margin: 8px 0;
}
.hero-sub {
  color: #cee0fb;
}
.hero-stat {
  min-width: 130px;
  text-align: right;
}
.hero-number {
  font-size: 36px;
  font-weight: 800;
}
.hero-label {
  color: #b6cdf0;
  font-size: 12px;
}
.card-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
  gap: 14px;
}
.entry-card {
  background: #fff;
  border-radius: 12px;
  padding: 18px;
  box-shadow: 0 6px 22px rgba(25, 45, 80, 0.06);
  cursor: pointer;
  border: 1px solid transparent;
  transition: 0.2s;
}
.entry-card:hover {
  border-color: #b9d3fb;
  transform: translateY(-2px);
}
.entry-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: #2778f2;
  margin-bottom: 18px;
}
.entry-name {
  font-size: 16px;
  font-weight: 700;
}
.entry-desc {
  margin-top: 7px;
  color: #8994a7;
  font-size: 12px;
}
</style>
