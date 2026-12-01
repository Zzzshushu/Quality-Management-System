<script setup>
import { computed, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { qualityStatApi } from '../../api/m13';
import { useAuthStore } from '../../store/auth';
import { workspaceGroups, workspaceUrl } from '../../utils/workspace-navigation';

const auth = useAuthStore();
const entries = computed(() =>
  Object.fromEntries(
    workspaceGroups(auth.menuItems, auth.permissions)
      .flatMap((group) => group.entries)
      .map((item) => [item.key, item])
  )
);
const pending = computed(() =>
  [
    { key: 'iqc', title: 'IQC 检验单', state: '待检', status: 1 },
    { key: '8d', title: '8D 报告', state: '待审核', status: 2 },
    { key: 'capa', title: 'CAPA 改进', state: '待验证', status: 2 }
  ].filter((item) => entries.value[item.key])
);
const shortcuts = computed(() => {
  const canCreateComplaint = auth.hasPermission('cmp:save');
  return [
    { key: 'iqc', title: 'IQC 检验单' },
    { key: 'complaint', title: canCreateComplaint ? '登记客诉' : '客诉处理', primary: canCreateComplaint, params: canCreateComplaint ? { action: 'create' } : {} },
    { key: 'ncr', title: '不合格与 MRB' },
    { key: 'lab', title: '实验室样品', permission: 'lab:sample:list', params: { tab: 'sample' } },
    { key: 'ipqc', title: 'IPQC 巡检' },
    { key: 'fqc', title: 'FQC/OQC 检验' },
    { key: 'document', title: '体系文件与稽核' },
    { key: 'report', title: 'Excel 报表导出' }
  ].filter((item) => entries.value[item.key] && auth.hasPermission(item.permission)).slice(0, 6);
});

const summary = ref(null);
const overviewState = ref('idle');
const dashboard = computed(() => entries.value.dashboard && auth.hasPermission('stat:dashboard'));
const quantity = new Intl.NumberFormat('zh-CN', { maximumFractionDigits: 2 });
const metrics = computed(() => {
  if (!summary.value) return [];
  return [
    { label: '检验数量', value: quantity.format(summary.value.inspect_qty), unit: '件' },
    { label: '检验良率', value: Number(summary.value.yield_rate).toFixed(2), unit: '%' },
    { label: '不良数量', value: quantity.format(summary.value.defect_qty), unit: '件' }
  ];
});

function localDate(date) {
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${date.getFullYear()}-${month}-${day}`;
}

async function loadOverview() {
  if (!dashboard.value) return;
  overviewState.value = 'loading';
  const end = new Date();
  const start = new Date(end);
  start.setDate(end.getDate() - 29);
  try {
    const result = await qualityStatApi.dashboard({
      start_date: localDate(start), end_date: localDate(end), stat_type: 1, dim_type: 1
    });
    summary.value = Number(result.summary?.inspect_qty) > 0 ? result.summary : null;
    overviewState.value = summary.value ? 'ready' : 'empty';
  } catch {
    overviewState.value = 'error';
  }
}

function open(key, params) {
  const item = entries.value[key];
  if (item) uni.navigateTo({ url: workspaceUrl(item, params) });
}
</script>

<template>
  <AppShell @ready="loadOverview">
    <view class="workbench" :class="{ 'has-overview': dashboard }">
      <view class="pending-panel">
        <view class="panel-heading">
          <view class="panel-title">待处理业务</view>
          <view v-if="pending.length" class="panel-subtitle">按单据状态查看</view>
        </view>
        <view v-if="pending.length" class="pending-list">
          <button
            v-for="item in pending"
            :key="item.key"
            class="pending-row"
            @click="open(item.key, { status: item.status })"
          >
            <text class="pending-title">{{ item.title }}</text>
            <text class="status-tag">{{ item.state }}</text>
            <text class="pending-action">查看 <text aria-hidden="true">→</text></text>
          </button>
        </view>
        <view v-else class="pending-empty">当前角色暂无待处理业务入口。</view>
      </view>

      <view v-if="shortcuts.length" class="work-panel shortcut-panel">
        <view class="panel-heading">
          <view class="panel-title">常用操作</view>
        </view>
        <view class="shortcut-grid">
          <button
            v-for="item in shortcuts"
            :key="item.key"
            class="shortcut-card"
            :class="{ 'shortcut-primary': item.primary }"
            @click="open(item.key, item.params)"
          >
            <text>{{ item.title }}</text>
            <text v-if="item.primary" class="shortcut-arrow" aria-hidden="true">＋</text>
          </button>
        </view>
      </view>

      <view v-if="dashboard" class="work-panel overview-panel">
        <view class="panel-heading overview-heading">
          <view>
            <view class="panel-title">品质概览</view>
            <view class="panel-period">近 30 天 · 整体</view>
          </view>
          <button class="overview-link" @click="open('dashboard')">查看品质看板 →</button>
        </view>
        <view v-if="metrics.length" class="metrics-grid">
          <view v-for="item in metrics" :key="item.label" class="metric">
            <view class="metric-label">{{ item.label }}</view>
            <view class="metric-value">{{ item.value }}<text class="metric-unit">{{ item.unit }}</text></view>
          </view>
        </view>
        <view v-else class="message" role="status">
          {{ overviewState === 'error' ? '品质数据暂时无法加载。' : overviewState === 'empty' ? '近 30 天暂无检验数据。' : '正在加载品质数据…' }}
        </view>
      </view>
      <view v-if="!pending.length && !shortcuts.length && !dashboard" class="message menu-message">
        可从左侧菜单查看当前账号有权限的模块。
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.workbench {
  display: grid;
  max-width: 1240px;
  align-items: start;
  gap: 16px;
  margin: 0 auto;
  padding-bottom: 16px;
}
.pending-panel,
.work-panel {
  min-width: 0;
  padding: 20px;
  border: 1px solid var(--qms-border);
  border-radius: var(--qms-radius);
  background: var(--qms-surface);
}
.panel-heading {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 5px 12px;
  margin-bottom: 12px;
}
.panel-title {
  color: var(--qms-heading);
  font-size: 17px;
  font-weight: 700;
}
.panel-subtitle,
.panel-period {
  color: var(--qms-text-secondary);
  font-size: 12px;
}
.panel-period {
  margin-top: 3px;
}
.pending-list {
  border-top: 1px solid var(--qms-border);
}
.pending-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto;
  align-items: center;
  gap: 16px;
  width: 100%;
  min-height: 54px;
  margin: 0;
  padding: 9px 8px;
  border-radius: 0;
  background: transparent;
  color: var(--qms-heading);
  font-size: 14px;
  line-height: 1.4;
  text-align: left;
}
.pending-row + .pending-row {
  border-top: 1px solid var(--qms-border);
}
.pending-row:hover,
.pending-row:focus-visible {
  background: var(--qms-surface-muted);
}
.status-tag {
  min-width: 48px;
  padding: 3px 8px;
  border-radius: 3px;
  color: var(--qms-warning-ink, #815210);
  background: var(--qms-warning-soft);
  font-size: 12px;
  font-weight: 600;
  text-align: center;
  white-space: nowrap;
}
.pending-action,
.shortcut-arrow,
.overview-link {
  color: var(--qms-primary);
  white-space: nowrap;
}
.pending-action {
  font-size: 13px;
}
.shortcut-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
}
.shortcut-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  min-width: 0;
  width: 100%;
  min-height: 46px;
  padding: 8px 12px;
  margin: 0;
  border: 1px solid var(--qms-border);
  border-radius: 4px;
  background: var(--qms-surface);
  color: var(--qms-heading);
  font-size: 14px;
  line-height: 1.4;
  text-align: left;
}
.shortcut-card:hover,
.shortcut-card:focus-visible {
  border-color: var(--qms-primary);
  background: var(--qms-primary-soft);
  color: var(--qms-primary-hover);
}
.shortcut-card.shortcut-primary {
  border-color: var(--qms-primary);
  background: var(--qms-primary);
  color: white;
}
.shortcut-card.shortcut-primary:hover,
.shortcut-card.shortcut-primary:focus-visible {
  background: var(--qms-primary-hover);
}
.shortcut-primary .shortcut-arrow {
  color: inherit;
}
.overview-link {
  margin: 0;
  padding: 5px 0;
  background: transparent;
  font-size: 13px;
  line-height: 1.4;
}
.overview-link:hover,
.overview-link:focus-visible {
  color: var(--qms-primary-hover);
  text-decoration: underline;
}
.pending-row::after,
.shortcut-card::after,
.overview-link::after {
  border: 0;
}
.metrics-grid {
  display: grid;
  border-top: 1px solid var(--qms-border);
}
.metric {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
  min-width: 0;
  padding: 10px 0;
}
.metric + .metric {
  border-top: 1px solid var(--qms-border);
}
.metric-label,
.metric-unit,
.message,
.pending-empty {
  color: var(--qms-text-secondary);
  font-size: 13px;
}
.metric-value {
  color: var(--qms-heading);
  font-size: 20px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  overflow-wrap: anywhere;
  text-align: right;
}
.metric-unit {
  margin-left: 4px;
  font-weight: 400;
}
.menu-message {
  padding: 0 4px;
}
@media (min-width: 960px) {
  .workbench.has-overview {
    grid-template-columns: minmax(0, 2fr) minmax(260px, 1fr);
  }
  .has-overview .overview-panel {
    grid-column: 2;
    grid-row: 1;
  }
  .has-overview .shortcut-panel {
    grid-column: 1 / -1;
    grid-row: 2;
  }
}
@media (max-width: 580px) {
  .workbench {
    gap: 12px;
  }
  .pending-panel,
  .work-panel {
    padding: 14px;
  }
  .pending-row {
    gap: 8px;
  }
  .shortcut-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 340px) {
  .shortcut-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
