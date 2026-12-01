<script setup>
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { reportApi } from '../../api/m14';
import { fileApi } from '../../api/system';
import { API_BASE_URL, TOKEN_KEY } from '../../config';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const reportOptions = [
  {
    value: 'inspection_summary',
    label: '检验汇总报表',
    desc: '按检验单汇总产品、物料、工序、供应商、数量、判定与不良数量',
    tag: 'IQC / IPQC / FQC / OQC'
  },
  {
    value: 'defect_ledger',
    label: '不良台账',
    desc: '逐条导出不良代码、描述、严重度、数量、责任人与来源检验单',
    tag: 'DEFECT LEDGER'
  }
];
const inspectionTypes = ['', 'IQC', 'IPQC', 'FQC', 'OQC', 'FAI', 'PATROL'];
const today = new Date();
const monthStart = new Date(today.getFullYear(), today.getMonth(), 1);
const form = reactive({
  report_type: 'inspection_summary',
  date_from: formatDate(monthStart),
  date_to: formatDate(today),
  inspection_type: '',
  product_id: '',
  process_id: '',
  supplier_id: ''
});
const exporting = ref(false);
const error = ref('');
const task = ref(null);
let pollTimer = null;
let pollCount = 0;

const canExport = computed(() => auth.hasPermission('report:export'));
const dateRangeError = computed(() => {
  if (!form.date_from || !form.date_to) return '请选择报表开始日期和结束日期';
  if (form.date_from > form.date_to) return '开始日期不能晚于结束日期';
  const start = Date.parse(form.date_from + 'T00:00:00Z');
  const end = Date.parse(form.date_to + 'T00:00:00Z');
  if (end - start > 366 * 86400000) return '报表时间范围不能超过 366 天';
  return '';
});
const statusText = computed(
  () =>
    ({ PENDING: '排队中', RUNNING: '正在生成', SUCCESS: '导出完成', FAILED: '导出失败' })[task.value?.status] ||
    '待提交'
);

function formatDate(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function optionalId(value) {
  return value === '' || value === null ? undefined : Number(value);
}

async function startExport() {
  if (!canExport.value || exporting.value || dateRangeError.value) return;
  error.value = '';
  task.value = null;
  exporting.value = true;
  try {
    task.value = await reportApi.create({
      report_type: form.report_type,
      date_from: form.date_from,
      date_to: form.date_to,
      inspection_type: form.inspection_type || undefined,
      product_id: optionalId(form.product_id),
      process_id: optionalId(form.process_id),
      supplier_id: optionalId(form.supplier_id)
    });
    if (task.value?.status === 'SUCCESS') {
      uni.showToast({ title: '导出已完成', icon: 'success' });
    } else {
      beginPolling();
    }
  } catch (exception) {
    error.value = exception?.message || '导出任务创建失败';
  } finally {
    exporting.value = false;
  }
}

function beginPolling() {
  stopPolling();
  pollCount = 0;
  pollTimer = setInterval(async () => {
    if (!task.value?.task_id) return stopPolling();
    pollCount++;
    try {
      task.value = await reportApi.status(task.value.task_id);
      if (task.value.status === 'SUCCESS') {
        stopPolling();
        uni.showToast({ title: '导出已完成', icon: 'success' });
      } else if (task.value.status === 'FAILED' || pollCount >= 180) {
        stopPolling();
        if (task.value.status !== 'FAILED') error.value = '等待导出超时，请稍后到附件管理中查看或重新导出';
      }
    } catch (exception) {
      stopPolling();
      error.value = exception?.message || '导出状态查询失败';
    }
  }, 1000);
}

function stopPolling() {
  if (pollTimer) clearInterval(pollTimer);
  pollTimer = null;
}

async function downloadFile() {
  const readyTask = task.value;
  if (!readyTask?.task_id || readyTask.status !== 'SUCCESS') return;
  if (typeof window !== 'undefined') {
    try {
      const buffer = await fileApi.download(readyTask.task_id);
      const url = URL.createObjectURL(
        new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
      );
      const link = document.createElement('a');
      link.href = url;
      link.download = readyTask.file_name;
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) {
      uni.showToast({ title: error.message || '下载失败', icon: 'none' });
    }
    return;
  }
  const token = uni.getStorageSync(TOKEN_KEY);
  uni.downloadFile({
    url: `${API_BASE_URL}/api/file/download?id=${encodeURIComponent(readyTask.task_id)}`,
    header: token ? { Authorization: `Bearer ${token}` } : {},
    success(result) {
      if (result.statusCode === 200)
        uni.openDocument({
          filePath: result.tempFilePath,
          fileType: 'xlsx',
          showMenu: true,
          fail: () => uni.showToast({ title: '文件无法打开，请重新导出', icon: 'none' })
        });
      else uni.showToast({ title: '文件尚未就绪', icon: 'none' });
    },
    fail() {
      uni.showToast({ title: '下载失败', icon: 'none' });
    }
  });
}

onBeforeUnmount(stopPolling);
</script>

<template>
  <AppShell>
    <view class="report-page">
      <view class="hero">
        <view class="hero-copy">
          <view class="eyebrow">M14 · REPORT CENTER</view>
          <view class="hero-title">质量报表与异步导出</view>
          <view class="hero-sub">检验汇总、不良台账统一生成 Excel，长任务后台执行并登记到附件中心</view>
        </view>
        <view class="hero-badge"><text>XLSX</text><view>异步任务 · 最长 900 秒</view></view>
      </view>

      <view class="layout">
        <view class="panel form-panel">
          <view class="panel-head"
            ><view
              ><view class="panel-title">选择报表</view
              ><view class="panel-sub">报表数据来自检验单与不良记录业务表</view></view
            ></view
          >
          <view class="report-options">
            <button
              v-for="item in reportOptions"
              :key="item.value"
              class="report-option"
              :class="{ active: form.report_type === item.value }"
              @click="form.report_type = item.value"
              :aria-pressed="form.report_type === item.value"
            >
              <view class="option-top"
                ><view class="option-radio"><view v-if="form.report_type === item.value" /></view
                ><text>{{ item.label }}</text
                ><text class="option-tag">{{ item.tag }}</text></view
              >
              <view class="option-desc">{{ item.desc }}</view>
            </button>
          </view>

          <view class="filter-grid">
            <view class="field">
              <text>开始日期 *</text>
              <picker mode="date" :value="form.date_from" @change="form.date_from = $event.detail.value">
                <view class="date-trigger" :aria-label="'开始日期 ' + form.date_from">
                  {{ form.date_from || '请选择开始日期' }}
                  <view class="calendar-icon" aria-hidden="true" />
                </view>
              </picker>
            </view>
            <view class="field">
              <text>结束日期 *</text>
              <picker mode="date" :value="form.date_to" @change="form.date_to = $event.detail.value">
                <view class="date-trigger" :aria-label="'结束日期 ' + form.date_to">
                  {{ form.date_to || '请选择结束日期' }}
                  <view class="calendar-icon" aria-hidden="true" />
                </view>
              </picker>
            </view>
            <label class="field"
              ><text>检验类型</text
              ><select v-model="form.inspection_type">
                <option v-for="type in inspectionTypes" :key="type" :value="type">{{ type || '全部类型' }}</option>
              </select></label
            >
            <label class="field"
              ><text>产品 ID</text><input v-model="form.product_id" type="number" placeholder="可选"
            /></label>
            <label class="field"
              ><text>工序 ID</text><input v-model="form.process_id" type="number" placeholder="可选"
            /></label>
            <label class="field"
              ><text>供应商 ID</text><input v-model="form.supplier_id" type="number" placeholder="可选"
            /></label>
            <view v-if="dateRangeError" class="date-error" role="alert">{{ dateRangeError }}</view>
          </view>

          <view v-if="error" class="error-banner">{{ error }}</view>
          <view class="actions">
            <view class="scope-note">单次范围不超过 366 天，超过 100000 行请缩小范围</view>
            <button class="primary" :disabled="!canExport || exporting || !!dateRangeError" @click="startExport">
              {{ exporting ? '正在提交' : '生成 Excel' }}
            </button>
          </view>
          <view v-if="!canExport" class="permission-note">当前账号无 report:export 权限，请联系管理员授权。</view>
        </view>

        <view class="side-column">
          <view class="panel task-panel">
            <view class="panel-head"
              ><view
                ><view class="panel-title">导出任务</view><view class="panel-sub">查看生成进度并下载文件</view></view
              ><view class="status-pill" :class="`status-${(task?.status || 'IDLE').toLowerCase()}`">{{
                statusText
              }}</view></view
            >
            <view v-if="task" class="task-content">
              <view class="task-file">{{ task.file_name }}</view>
              <view class="task-meta"
                ><text>任务 #{{ task.task_id }}</text
                ><text>{{ task.row_count || 0 }} 行</text><text>{{ task.elapsed_seconds || 0 }} 秒</text></view
              >
              <view v-if="task.status === 'FAILED'" class="task-error">{{ task.error_message || '导出失败' }}</view>
              <button v-if="task.status === 'SUCCESS'" class="download-button" @click="downloadFile">
                打开 / 下载 Excel
              </button>
              <view v-else-if="task.status !== 'FAILED'" class="progress-note"
                ><view class="pulse" />后台正在查询并生成文件，页面会自动更新。</view
              >
            </view>
            <view v-else class="empty-task"
              ><view class="empty-icon">XL</view><view>生成 Excel 后，这里会显示进度和下载入口。</view></view
            >
          </view>
        </view>
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.report-page {
  max-width: 1480px;
  margin: 0 auto;
  color: #1d2b44;
}
.hero {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  padding: 27px 30px;
  border-radius: 18px;
  color: #fff;
  background: var(--qms-header-gradient);
  box-shadow: 0 16px 34px rgba(20, 42, 82, 0.18);
}
.eyebrow {
  color: #91baff;
  font-size: 11px;
  letter-spacing: 1.7px;
  font-weight: 700;
}
.hero-title {
  margin-top: 7px;
  font-size: 29px;
  font-weight: 800;
}
.hero-sub {
  margin-top: 8px;
  color: #bdcce8;
  font-size: 13px;
}
.hero-badge {
  min-width: 190px;
  padding: 15px 18px;
  border: 1px solid rgba(255, 255, 255, 0.16);
  border-radius: 13px;
  background: rgba(255, 255, 255, 0.08);
}
.hero-badge text {
  color: #8ec4ff;
  font-size: 24px;
  font-weight: 850;
  letter-spacing: 1px;
}
.hero-badge view {
  margin-top: 5px;
  color: #c8d5eb;
  font-size: 10px;
}
.layout {
  display: grid;
  grid-template-columns: minmax(0, 1.55fr) minmax(310px, 0.75fr);
  gap: 16px;
  margin-top: 16px;
}
.panel {
  padding: 20px;
  border: 1px solid var(--qms-border);
  border-radius: 14px;
  background: var(--qms-surface);
  box-shadow: 0 8px 20px rgba(38, 61, 96, 0.04);
}
.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
}
.panel-title {
  color: #263750;
  font-size: 15px;
  font-weight: 750;
}
.panel-sub {
  margin-top: 5px;
  color: var(--qms-text-secondary);
  font-size: 10px;
}
.report-options {
  display: grid;
  gap: 10px;
  margin-top: 17px;
}
.report-option {
  padding: 14px 15px;
  border: 1px solid var(--qms-border);
  border-radius: 10px;
  background: #fbfcff;
  cursor: pointer;
  transition: 0.18s ease;
}
.report-option.active {
  border-color: #4382e7;
  background: #f3f8ff;
  box-shadow: 0 5px 14px rgba(41, 108, 216, 0.09);
}
.option-top {
  display: flex;
  align-items: center;
  gap: 9px;
  color: #2e405c;
  font-size: 13px;
  font-weight: 720;
}
.option-radio {
  width: 16px;
  height: 16px;
  border: 1px solid #bdc9da;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}
.option-radio view {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #286fe1;
}
.option-tag {
  margin-left: auto;
  color: #7b8da8;
  font-size: 9px;
  font-weight: 600;
}
.option-desc {
  margin: 7px 0 0 25px;
  color: var(--qms-text-secondary);
  font-size: 11px;
  line-height: 1.55;
}
.filter-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
  margin-top: 18px;
  padding-top: 17px;
  border-top: 1px solid #eef2f7;
}
.field {
  display: flex;
  flex-direction: column;
  gap: 7px;
}
.field text {
  color: var(--qms-text-secondary);
  font-size: 11px;
}
.field input,
.field select,
.date-trigger {
  height: 36px;
  box-sizing: border-box;
  padding: 7px 10px;
  border: 1px solid var(--qms-border);
  border-radius: 7px;
  background: #fbfcfe;
  color: #273750;
  font-size: 12px;
}
.date-trigger {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  cursor: pointer;
  font-variant-numeric: tabular-nums;
}
.calendar-icon {
  width: 14px;
  height: 13px;
  flex-shrink: 0;
  border: 1px solid var(--qms-text-secondary);
  border-radius: 3px;
  background: linear-gradient(var(--qms-text-secondary), var(--qms-text-secondary)) 0 3px / 100% 1px no-repeat;
}
.date-error {
  grid-column: 1 / -1;
  color: var(--qms-danger);
  font-size: 12px;
}
.error-banner {
  margin-top: 14px;
  padding: 10px 12px;
  border-radius: 8px;
  color: #a62f2f;
  background: #fff1f1;
  font-size: 11px;
}
.actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-top: 18px;
}
.scope-note {
  color: var(--qms-text-secondary);
  font-size: 10px;
  line-height: 1.5;
}
.primary,
.download-button {
  border: 0;
  border-radius: 8px;
  padding: 10px 18px;
  color: #fff;
  background: var(--qms-primary);
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}
.primary[disabled] {
  opacity: 0.5;
  cursor: not-allowed;
}
.permission-note {
  margin-top: 12px;
  color: #b06822;
  font-size: 11px;
}
.side-column {
  display: grid;
  align-content: start;
  gap: 16px;
}
.status-pill {
  padding: 5px 10px;
  border-radius: 14px;
  color: #60708b;
  background: #eef2f8;
  font-size: 10px;
  font-weight: 700;
}
.status-pending,
.status-running {
  color: #225fa8;
  background: #e9f2ff;
}
.status-success {
  color: #137054;
  background: #e6f7ef;
}
.status-failed {
  color: #b33b3b;
  background: #fff0ef;
}
.task-content {
  margin-top: 18px;
}
.task-file {
  color: #2d405e;
  font-size: 14px;
  font-weight: 720;
  word-break: break-all;
}
.task-meta {
  display: flex;
  gap: 13px;
  margin-top: 11px;
  color: #8b99ad;
  font-size: 10px;
}
.task-error {
  margin-top: 13px;
  padding: 10px;
  border-radius: 7px;
  color: #a93636;
  background: #fff1f1;
  font-size: 10px;
}
.download-button {
  width: 100%;
  margin-top: 17px;
}
.progress-note {
  display: flex;
  align-items: center;
  gap: 9px;
  margin-top: 16px;
  color: #55708f;
  font-size: 10px;
}
.pulse {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #2b79e9;
  box-shadow: 0 0 0 5px rgba(43, 121, 233, 0.12);
  animation: pulse 1.4s infinite;
}
.empty-task {
  min-height: 190px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  color: var(--qms-text-secondary);
  font-size: 11px;
  text-align: center;
}
.empty-icon {
  width: 48px;
  height: 48px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 13px;
  color: #5d86c7;
  background: #eef4fe;
  font-size: 13px;
  font-weight: 800;
}
@keyframes pulse {
  0%,
  100% {
    box-shadow: 0 0 0 3px rgba(43, 121, 233, 0.12);
  }
  50% {
    box-shadow: 0 0 0 7px rgba(43, 121, 233, 0.04);
  }
}
@media (max-width: 980px) {
  .layout {
    grid-template-columns: 1fr;
  }
  .filter-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 620px) {
  .hero {
    flex-direction: column;
    align-items: flex-start;
    padding: 22px;
  }
  .hero-title {
    font-size: 24px;
  }
  .hero-badge {
    min-width: 0;
    width: 100%;
    box-sizing: border-box;
  }
  .filter-grid {
    grid-template-columns: 1fr;
  }
  .actions {
    align-items: flex-end;
  }
  .panel {
    padding: 16px;
  }
}
.report-option { width: 100%; margin: 0; text-align: left; line-height: 1.45; }
.report-option::after { border: 0; }
.form-panel .actions { align-items: center; gap: 10px; }
.form-panel .actions .primary { margin-inline-start: auto; }
.task-file, .task-path { overflow-wrap: anywhere; }
@media (max-width: 540px) {
  .report-page .filter-grid { grid-template-columns: minmax(0, 1fr); }
  .form-panel .actions .primary { width: 100%; margin: 0; }
}
</style>
