<script setup>
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { reportApi } from '../../api/m14';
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
  if (!canExport.value || exporting.value) return;
  error.value = '';
  task.value = null;
  if (!form.date_from || !form.date_to) {
    error.value = '请选择报表开始日期和结束日期';
    return;
  }
  if (form.date_from > form.date_to) {
    error.value = '开始日期不能晚于结束日期';
    return;
  }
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

function downloadFile() {
  if (!task.value?.file_path || task.value.status !== 'SUCCESS') return;
  const token = uni.getStorageSync(TOKEN_KEY);
  const separator = task.value.file_path.includes('?') ? '&' : '?';
  const url = `${API_BASE_URL}${task.value.file_path}${token ? `${separator}token=${encodeURIComponent(token)}` : ''}`;
  if (typeof window !== 'undefined') {
    window.open(url, '_blank');
    return;
  }
  uni.downloadFile({
    url,
    success(result) {
      if (result.statusCode === 200) uni.openDocument({ filePath: result.tempFilePath, showMenu: true });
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
            <view
              v-for="item in reportOptions"
              :key="item.value"
              class="report-option"
              :class="{ active: form.report_type === item.value }"
              @click="form.report_type = item.value"
            >
              <view class="option-top"
                ><view class="option-radio"><view v-if="form.report_type === item.value" /></view
                ><text>{{ item.label }}</text
                ><text class="option-tag">{{ item.tag }}</text></view
              >
              <view class="option-desc">{{ item.desc }}</view>
            </view>
          </view>

          <view class="filter-grid">
            <label class="field"><text>开始日期 *</text><input v-model="form.date_from" type="date" /></label>
            <label class="field"><text>结束日期 *</text><input v-model="form.date_to" type="date" /></label>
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
          </view>

          <view v-if="error" class="error-banner">{{ error }}</view>
          <view class="actions">
            <view class="scope-note">单次范围不超过 366 天，超过 100000 行请缩小范围</view>
            <button class="primary" :disabled="!canExport || exporting" @click="startExport">
              {{ exporting ? '正在提交' : '生成 Excel' }}
            </button>
          </view>
          <view v-if="!canExport" class="permission-note">当前账号无 report:export 权限，请联系管理员授权。</view>
        </view>

        <view class="side-column">
          <view class="panel task-panel">
            <view class="panel-head"
              ><view
                ><view class="panel-title">导出任务</view><view class="panel-sub">POST /api/report/export</view></view
              ><view class="status-pill" :class="`status-${(task?.status || 'IDLE').toLowerCase()}`">{{
                statusText
              }}</view></view
            >
            <view v-if="task" class="task-content">
              <view class="task-file">{{ task.file_name }}</view>
              <view class="task-path">{{ task.file_path }}</view>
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
              ><view class="empty-icon">XL</view><view>提交报表后会在这里显示生成进度与 file_path。</view></view
            >
          </view>

          <view class="panel pipeline-panel">
            <view class="panel-title">处理链路</view>
            <view class="pipeline-row"
              ><text>1</text><view><strong>创建任务</strong><span>qms_file 登记 file_path 与申请人</span></view></view
            >
            <view class="pipeline-row"
              ><text>2</text
              ><view><strong>后台执行</strong><span>php think qms:report:export &lt;task_id&gt;</span></view></view
            >
            <view class="pipeline-row"
              ><text>3</text
              ><view><strong>下载文件</strong><span>生成 /storage/export/*.xlsx 并回写大小</span></view></view
            >
            <view class="pipeline-foot">数据库仍为 41 张表，无新增物理外键。</view>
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
.field select {
  height: 36px;
  box-sizing: border-box;
  padding: 7px 10px;
  border: 1px solid var(--qms-border);
  border-radius: 7px;
  background: #fbfcfe;
  color: #273750;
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
.task-path {
  margin-top: 7px;
  padding: 8px 10px;
  border-radius: 7px;
  color: #6d7f99;
  background: #f5f8fc;
  font-size: 10px;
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
.pipeline-panel .panel-title {
  margin-bottom: 15px;
}
.pipeline-row {
  display: flex;
  gap: 11px;
  padding: 10px 0;
  border-bottom: 1px solid #f0f3f8;
}
.pipeline-row > text {
  width: 22px;
  height: 22px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  border-radius: 7px;
  color: #2f70cc;
  background: #edf4ff;
  font-size: 10px;
  font-weight: 800;
}
.pipeline-row view {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.pipeline-row strong {
  color: #3b4d68;
  font-size: 11px;
}
.pipeline-row span {
  color: var(--qms-text-secondary);
  font-size: 9px;
  line-height: 1.5;
  word-break: break-all;
}
.pipeline-foot {
  margin-top: 13px;
  color: var(--qms-text-secondary);
  font-size: 9px;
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
</style>
