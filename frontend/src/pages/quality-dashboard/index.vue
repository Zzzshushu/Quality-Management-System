<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { qualityStatApi, kpiApi } from '../../api/m13';

const loading = ref(false);
const error = ref('');
const yieldData = ref({ summary: {}, list: [], meta: {} });
const defectData = ref({ summary: {}, list: [] });
const trendData = ref({ list: [] });
const dashboardData = ref({ kpis: [], alerts: [], data_freshness: {} });
const kpiData = ref({ list: [], total: 0 });

const today = new Date();
const endDefault = formatLocalDate(today);
const startDate = new Date(today);
startDate.setDate(startDate.getDate() - 29);
const startDefault = formatLocalDate(startDate);
const filters = reactive({ start_date: startDefault, end_date: endDefault, stat_type: 1, dim_type: 1, dim_id: '' });
const periodOptions = [
  { label: '按日', value: 1 },
  { label: '按周', value: 2 },
  { label: '按月', value: 3 }
];
const dimensionOptions = [
  { label: '整体', value: 1 },
  { label: '产品', value: 2 },
  { label: '工序', value: 3 },
  { label: '供应商', value: 4 }
];
const periodIndex = computed(() =>
  Math.max(
    0,
    periodOptions.findIndex((item) => item.value === Number(filters.stat_type))
  )
);
const dimensionIndex = computed(() =>
  Math.max(
    0,
    dimensionOptions.findIndex((item) => item.value === Number(filters.dim_type))
  )
);
const summary = computed(() => yieldData.value.summary || {});
const trendRows = computed(() => (trendData.value.list || []).slice(-14));
const topDefects = computed(() => (defectData.value.list || []).slice(0, 8));
const kpis = computed(() => kpiData.value.list || dashboardData.value.kpis || []);
const alerts = computed(() => dashboardData.value.alerts || []);
const cards = computed(() => [
  { label: '检验数量', value: formatQty(summary.value.inspect_qty), unit: '件', tone: 'blue' },
  { label: '良率', value: formatRate(summary.value.yield_rate), unit: '%', tone: 'green' },
  { label: '不良数量', value: formatQty(summary.value.defect_qty), unit: '件', tone: 'orange' },
  { label: '不良率', value: formatRate(summary.value.defect_rate), unit: '%', tone: 'red' }
]);

function formatQty(value) {
  return Number(value || 0).toLocaleString('zh-CN', { maximumFractionDigits: 2 });
}

function formatLocalDate(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function formatRate(value) {
  return Number(value || 0).toFixed(2);
}

function queryParams(extra = {}) {
  const params = {
    start_date: filters.start_date,
    end_date: filters.end_date,
    stat_type: Number(filters.stat_type),
    dim_type: Number(filters.dim_type),
    ...extra
  };
  if (filters.dim_id !== '' && Number(filters.dim_type) !== 1) params.dim_id = Number(filters.dim_id);
  return params;
}

async function loadData() {
  if (loading.value) return;
  loading.value = true;
  error.value = '';
  try {
    const params = queryParams();
    const [yieldResult, defectResult, trendResult, dashboardResult, kpiResult] = await Promise.all([
      qualityStatApi.yield(params),
      qualityStatApi.defect(params),
      qualityStatApi.trend(params),
      qualityStatApi.dashboard(params),
      kpiApi.list({ ...params, page: 1, page_size: 100 })
    ]);
    yieldData.value = yieldResult || { summary: {}, list: [] };
    defectData.value = defectResult || { summary: {}, list: [] };
    trendData.value = trendResult || { list: [] };
    dashboardData.value = dashboardResult || { kpis: [], alerts: [], data_freshness: {} };
    kpiData.value = kpiResult || { list: [], total: 0 };
  } catch (exception) {
    error.value = exception?.message || '品质数据加载失败';
  } finally {
    loading.value = false;
  }
}

function onPeriodChange(event) {
  filters.stat_type = periodOptions[Number(event.detail.value)]?.value || 1;
  loadData();
}

function onDimensionChange(event) {
  filters.dim_type = dimensionOptions[Number(event.detail.value)]?.value || 1;
  if (filters.dim_type === 1) filters.dim_id = '';
  loadData();
}

function resetFilters() {
  Object.assign(filters, { start_date: startDefault, end_date: endDefault, stat_type: 1, dim_type: 1, dim_id: '' });
  loadData();
}

function barHeight(value) {
  return `${Math.max(2, Math.min(100, Number(value || 0)))}%`;
}
function defectWidth(value) {
  return `${Math.max(2, Math.min(100, Number(value || 0)))}%`;
}
function statusClass(status) {
  return `status-${String(status || 'NO_DATA').toLowerCase()}`;
}
onMounted(loadData);

function goReport() {
  uni.navigateTo({ url: '/pages/report/index' });
}
</script>

<template>
  <AppShell>
    <view class="dashboard">
      <view class="hero">
        <view>
          <view class="eyebrow">M13 · QUALITY INTELLIGENCE</view>
          <view class="hero-title">品质数据看板</view>
          <view class="hero-sub">良率、不良趋势与 KPI 预警统一视图</view>
        </view>
        <view class="hero-right">
          <view class="freshness">统计快照：{{ dashboardData.data_freshness?.latest_stat_date || '待生成' }}</view>
          <view class="hero-actions">
            <button class="ghost-button" @click="loadData">刷新数据</button>
            <button class="export-button" @click="goReport">报表导出</button>
          </view>
        </view>
      </view>

      <view class="filter-panel">
        <label class="filter-field"><text>开始日期</text><input v-model="filters.start_date" type="date" /></label>
        <label class="filter-field"><text>结束日期</text><input v-model="filters.end_date" type="date" /></label>
        <picker :range="periodOptions" range-key="label" :value="periodIndex" @change="onPeriodChange">
          <view class="filter-field picker-field"
            ><text>统计周期</text><view>{{ periodOptions[periodIndex]?.label }}</view></view
          >
        </picker>
        <picker :range="dimensionOptions" range-key="label" :value="dimensionIndex" @change="onDimensionChange">
          <view class="filter-field picker-field"
            ><text>统计维度</text><view>{{ dimensionOptions[dimensionIndex]?.label }}</view></view
          >
        </picker>
        <label v-if="Number(filters.dim_type) !== 1" class="filter-field dim-field"
          ><text>维度对象 ID</text><input v-model="filters.dim_id" type="number" placeholder="可选，留空看全部"
        /></label>
        <view class="filter-actions"
          ><button class="primary-button" @click="loadData">查询</button
          ><button class="text-button" @click="resetFilters">重置</button></view
        >
      </view>

      <view v-if="error" class="error-banner">{{ error }}</view>
      <view v-if="loading" class="loading-banner">正在读取品质统计快照…</view>
      <view class="summary-grid">
        <view v-for="card in cards" :key="card.label" class="summary-card" :class="`tone-${card.tone}`">
          <view class="card-label">{{ card.label }}</view>
          <view class="card-value"
            >{{ card.value }}<text>{{ card.unit }}</text></view
          >
          <view class="card-foot">{{ yieldData.meta?.start_date }} 至 {{ yieldData.meta?.end_date }}</view>
        </view>
      </view>

      <view class="main-grid">
        <view class="panel trend-panel">
          <view class="panel-head"
            ><view
              ><view class="panel-title">良率 / 不良率趋势</view
              ><view class="panel-sub">最近 {{ trendRows.length }} 个统计点</view></view
            ><view class="legend"><text class="dot yield-dot" />良率 <text class="dot defect-dot" />不良率</view></view
          >
          <view v-if="trendRows.length" class="trend-chart">
            <view v-for="point in trendRows" :key="`${point.stat_date}-${point.dim_id}`" class="trend-column">
              <view class="bar-area"
                ><view class="bar yield-bar" :style="{ height: barHeight(point.yield_rate) }"
                  ><text>{{ formatRate(point.yield_rate) }}</text></view
                ><view class="bar defect-bar" :style="{ height: barHeight(point.defect_rate) }"
                  ><text>{{ formatRate(point.defect_rate) }}</text></view
                ></view
              >
              <view class="trend-label">{{ point.stat_date?.slice(5) }}</view>
            </view>
          </view>
          <view v-else class="empty-state">当前范围暂无预计算统计快照，请运行统计任务。</view>
        </view>
        <view class="panel alert-panel">
          <view class="panel-head"
            ><view><view class="panel-title">KPI 预警</view><view class="panel-sub">目标值与阈值实时比对</view></view
            ><view class="alert-count">{{ alerts.length }}</view></view
          >
          <view v-if="kpis.length" class="kpi-list">
            <view v-for="kpi in kpis" :key="kpi.id" class="kpi-row">
              <view
                ><view class="kpi-name">{{ kpi.kpi_name }}</view
                ><view class="kpi-metric"
                  >当前 {{ kpi.current_value === null ? '—' : formatRate(kpi.current_value) }} · 目标
                  {{ formatRate(kpi.target_value) }} · 阈值 {{ formatRate(kpi.warn_value) }}</view
                ></view
              >
              <view class="status-pill" :class="statusClass(kpi.status)">{{ kpi.status_text }}</view>
            </view>
          </view>
          <view v-else class="empty-state">暂无 KPI 目标配置。</view>
        </view>
      </view>

      <view class="lower-grid">
        <view class="panel defect-panel">
          <view class="panel-head"
            ><view
              ><view class="panel-title">不良 Top 8</view><view class="panel-sub">来源：qms_defect_record</view></view
            ><view class="panel-total">不良 {{ formatQty(defectData.summary?.defect_detail_qty) }}</view></view
          >
          <view v-if="topDefects.length" class="defect-list">
            <view v-for="(item, index) in topDefects" :key="`${item.defect_code}-${index}`" class="defect-row">
              <view class="rank">{{ index + 1 }}</view>
              <view class="defect-info"
                ><view class="defect-topline"
                  ><text>{{ item.defect_name }}</text
                  ><text>{{ formatQty(item.defect_qty) }} 件</text></view
                ><view class="defect-track"
                  ><view class="defect-fill" :style="{ width: defectWidth(item.ratio) }" /></view
              ></view>
              <view class="ratio">{{ formatRate(item.ratio) }}%</view>
            </view>
          </view>
          <view v-else class="empty-state">当前范围暂无不良明细。</view>
        </view>
        <view class="panel detail-panel">
          <view class="panel-head"
            ><view
              ><view class="panel-title">统计范围说明</view
              ><view class="panel-sub">只读预计算结果，保障看板响应速度</view></view
            ></view
          >
          <view class="detail-lines">
            <view
              ><text>数据维度</text><strong>{{ yieldData.meta?.dimension_name || '整体' }}</strong></view
            >
            <view
              ><text>统计周期</text><strong>{{ yieldData.meta?.period_name || '日' }}</strong></view
            >
            <view
              ><text>快照行数</text><strong>{{ summary.record_count || 0 }}</strong></view
            >
            <view
              ><text>KPI 总数</text><strong>{{ kpiData.total || 0 }}</strong></view
            >
            <view
              ><text>数据状态</text><strong>{{ summary.data_status || 'NO_DATA' }}</strong></view
            >
          </view>
          <view class="pipeline-note"
            ><view class="pipeline-title">统计链路</view
            ><view class="pipeline">检验结果 → 日/周/月聚合 → qms_quality_stat → 看板 / KPI</view
            ><view class="hint">定时任务：php think qms:quality-stat:build</view></view
          >
        </view>
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.dashboard {
  max-width: 1540px;
  margin: 0 auto;
  color: #1b2a41;
}
.hero {
  display: flex;
  justify-content: space-between;
  gap: 24px;
  padding: 26px 28px;
  border-radius: 18px;
  background: var(--qms-header-gradient);
  color: #fff;
  box-shadow: 0 16px 34px rgba(20, 42, 82, 0.18);
}
.eyebrow {
  color: #8fb9ff;
  font-size: 11px;
  letter-spacing: 1.8px;
  font-weight: 700;
}
.hero-title {
  margin-top: 7px;
  font-size: 29px;
  font-weight: 800;
  letter-spacing: 0.5px;
}
.hero-sub {
  margin-top: 8px;
  color: #b9c9e8;
  font-size: 13px;
}
.hero-right {
  min-width: 290px;
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  justify-content: space-between;
}
.freshness {
  color: #b9c9e8;
  font-size: 12px;
}
.hero-actions {
  display: flex;
  gap: 9px;
}
button {
  border: 0;
  border-radius: 8px;
  padding: 9px 15px;
  font-size: 12px;
  cursor: pointer;
}
.ghost-button {
  color: #d9e8ff;
  background: rgba(255, 255, 255, 0.12);
  border: 1px solid rgba(255, 255, 255, 0.2);
}
.export-button {
  color: #fff;
  background: #2d78e8;
}
.filter-panel {
  display: flex;
  align-items: flex-end;
  flex-wrap: wrap;
  gap: 12px;
  padding: 15px 18px;
  margin: 16px 0;
  background: var(--qms-surface);
  border: 1px solid var(--qms-border);
  border-radius: 13px;
}
.filter-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 140px;
}
.filter-field text {
  color: #71809a;
  font-size: 11px;
}
.filter-field input,
.picker-field > view {
  height: 35px;
  box-sizing: border-box;
  padding: 8px 10px;
  border: 1px solid var(--qms-border);
  border-radius: 7px;
  color: #263750;
  background: #fbfcfe;
  font-size: 12px;
}
.dim-field {
  min-width: 170px;
}
.filter-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-left: auto;
}
.primary-button {
  background: var(--qms-primary);
  color: #fff;
  font-weight: 700;
}
.text-button {
  background: transparent;
  color: #547092;
}
.error-banner,
.loading-banner {
  padding: 11px 15px;
  margin-bottom: 14px;
  border-radius: 9px;
  font-size: 12px;
}
.error-banner {
  color: #a52d2d;
  background: #fff0f0;
  border: 1px solid #ffd1d1;
}
.loading-banner {
  color: #265eaa;
  background: #edf5ff;
  border: 1px solid #d6e7ff;
}
.summary-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 14px;
}
.summary-card {
  position: relative;
  overflow: hidden;
  padding: 18px 20px;
  border-radius: 14px;
  background: var(--qms-surface);
  border: 1px solid var(--qms-border);
  box-shadow: 0 8px 24px rgba(31, 55, 91, 0.05);
}
.summary-card::after {
  content: '';
  position: absolute;
  right: -18px;
  bottom: -28px;
  width: 92px;
  height: 92px;
  border-radius: 50%;
  opacity: 0.1;
  background: currentColor;
}
.tone-blue {
  color: #256fe6;
}
.tone-green {
  color: #15956d;
}
.tone-orange {
  color: #e28a18;
}
.tone-red {
  color: #d34848;
}
.card-label {
  color: #71809a;
  font-size: 12px;
}
.card-value {
  margin-top: 10px;
  color: #17263d;
  font-size: 30px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}
.card-value text {
  margin-left: 4px;
  color: var(--qms-text-secondary);
  font-size: 12px;
  font-weight: 500;
}
.card-foot {
  margin-top: 9px;
  color: var(--qms-text-secondary);
  font-size: 10px;
}
.main-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.7fr) minmax(330px, 1fr);
  gap: 14px;
  margin-top: 14px;
}
.lower-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.35fr) minmax(330px, 1fr);
  gap: 14px;
  margin-top: 14px;
}
.panel {
  background: var(--qms-surface);
  border: 1px solid var(--qms-border);
  border-radius: 14px;
  padding: 19px 20px;
  box-shadow: 0 8px 24px rgba(31, 55, 91, 0.04);
  min-width: 0;
}
.panel-head {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  align-items: flex-start;
}
.panel-title {
  font-size: 15px;
  font-weight: 750;
  color: #1d2d46;
}
.panel-sub {
  margin-top: 5px;
  color: var(--qms-text-secondary);
  font-size: 10px;
}
.legend {
  display: flex;
  align-items: center;
  gap: 6px;
  color: #7d899c;
  font-size: 10px;
}
.dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  display: inline-block;
  margin-left: 6px;
}
.yield-dot {
  background: #2e80ef;
}
.defect-dot {
  background: #ef7676;
}
.trend-chart {
  height: 250px;
  margin-top: 20px;
  display: flex;
  align-items: stretch;
  gap: 8px;
  padding: 0 3px;
  border-bottom: 1px solid #edf1f6;
}
.trend-column {
  flex: 1;
  min-width: 24px;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
}
.bar-area {
  flex: 1;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  gap: 2px;
}
.bar {
  position: relative;
  width: 42%;
  min-width: 5px;
  border-radius: 4px 4px 0 0;
}
.bar text {
  position: absolute;
  top: -16px;
  left: 50%;
  transform: translateX(-50%);
  color: var(--qms-text-secondary);
  font-size: 8px;
  white-space: nowrap;
}
.yield-bar {
  background: linear-gradient(180deg, #55a0ff, #246ee8);
}
.defect-bar {
  background: linear-gradient(180deg, #ff9b9b, #e76060);
}
.trend-label {
  height: 30px;
  padding-top: 8px;
  text-align: center;
  color: var(--qms-text-secondary);
  font-size: 8px;
  white-space: nowrap;
}
.alert-count {
  min-width: 27px;
  height: 27px;
  padding: 0 8px;
  box-sizing: border-box;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 14px;
  background: #fff0ef;
  color: #d44747;
  font-size: 12px;
  font-weight: 800;
}
.kpi-list {
  margin-top: 13px;
}
.kpi-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 11px 0;
  border-bottom: 1px solid #f0f3f8;
}
.kpi-row:last-child {
  border-bottom: 0;
}
.kpi-name {
  color: #30425d;
  font-size: 12px;
  font-weight: 650;
}
.kpi-metric {
  margin-top: 4px;
  color: var(--qms-text-secondary);
  font-size: 9px;
}
.status-pill {
  flex-shrink: 0;
  padding: 4px 8px;
  border-radius: 13px;
  font-size: 9px;
  font-weight: 700;
}
.status-ok {
  color: #167a5d;
  background: #e6f7f0;
}
.status-warning {
  color: #a56a00;
  background: #fff5dc;
}
.status-alert {
  color: #bc3535;
  background: #ffeded;
}
.status-no_data {
  color: #71809a;
  background: #eef2f7;
}
.panel-total {
  color: #d65f58;
  font-size: 11px;
}
.defect-list {
  margin-top: 16px;
}
.defect-row {
  display: flex;
  gap: 11px;
  align-items: center;
  padding: 8px 0;
}
.rank {
  width: 21px;
  height: 21px;
  border-radius: 6px;
  background: #eef3fa;
  color: #5c708f;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 9px;
  font-weight: 700;
}
.defect-info {
  flex: 1;
  min-width: 0;
}
.defect-topline {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  color: #40516b;
  font-size: 10px;
}
.defect-topline text:last-child {
  color: var(--qms-text-secondary);
}
.defect-track {
  height: 5px;
  margin-top: 7px;
  overflow: hidden;
  border-radius: 3px;
  background: #f0f3f8;
}
.defect-fill {
  height: 100%;
  border-radius: 3px;
  background: linear-gradient(90deg, #ffb782, #ee716a);
}
.ratio {
  width: 47px;
  text-align: right;
  color: #d45f54;
  font-size: 10px;
}
.detail-lines {
  margin-top: 18px;
}
.detail-lines > view {
  display: flex;
  justify-content: space-between;
  padding: 10px 0;
  border-bottom: 1px solid #f0f3f8;
  font-size: 11px;
}
.detail-lines text {
  color: #8b98ab;
}
.detail-lines strong {
  color: #34465f;
}
.pipeline-note {
  margin-top: 18px;
  padding: 13px 14px;
  border-radius: 10px;
  background: #f5f8fd;
  border: 1px solid #e8eef7;
}
.pipeline-title {
  color: #40536e;
  font-size: 11px;
  font-weight: 700;
}
.pipeline {
  margin-top: 7px;
  color: #2d6fbf;
  font-size: 10px;
  line-height: 1.6;
}
.hint {
  margin-top: 5px;
  color: #94a0b2;
  font-size: 9px;
  word-break: break-all;
}
.empty-state {
  padding: 50px 10px;
  text-align: center;
  color: var(--qms-text-secondary);
  font-size: 12px;
}
@media (max-width: 1100px) {
  .summary-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .main-grid,
  .lower-grid {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 680px) {
  .hero {
    flex-direction: column;
    padding: 20px;
  }
  .hero-right {
    min-width: 0;
    align-items: flex-start;
    gap: 12px;
  }
  .hero-title {
    font-size: 24px;
  }
  .summary-grid {
    grid-template-columns: 1fr 1fr;
    gap: 9px;
  }
  .summary-card {
    padding: 14px;
  }
  .card-value {
    font-size: 24px;
  }
  .filter-field {
    flex: 1 1 42%;
    min-width: 0;
  }
  .filter-actions {
    width: 100%;
    margin-left: 0;
  }
  .trend-chart {
    height: 210px;
    gap: 3px;
  }
  .bar text {
    display: none;
  }
  .panel {
    padding: 15px;
  }
}
.summary-grid, .main-grid, .lower-grid { min-width: 0; }
.summary-card, .panel, .filter-field { min-width: 0; }
.summary-card, .kpi-metric { font-variant-numeric: tabular-nums; }
.filter-panel { align-items: end; }
@media (max-width: 540px) {
  .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .filter-panel { grid-template-columns: minmax(0, 1fr); }
  .filter-actions { flex-wrap: wrap; }
}
</style>
