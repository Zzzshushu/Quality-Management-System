<script setup>
import { computed, reactive, ref } from 'vue';
import { onLoad } from '@dcloudio/uni-app';
import AppShell from '../../components/AppShell.vue';
import SearchableRecordSelect from '../../components/SearchableRecordSelect.vue';
import { baseDataApi } from '../../api/base';
import { equipmentApi, labSampleApi, labTaskApi } from '../../api/m09';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const activeTab = ref('sample');
const loading = ref(false);
const error = ref('');
const pageSize = 20;

const samples = ref([]);
const sampleTotal = ref(0);
const samplePage = ref(1);
const sampleFilters = reactive({ keyword: '', status: '', sample_type: '' });

const tasks = ref([]);
const taskTotal = ref(0);
const taskPage = ref(1);
const taskFilters = reactive({ keyword: '', status: '', test_type: '' });

const equipment = ref([]);
const equipmentTotal = ref(0);
const equipmentPage = ref(1);
const equipmentFilters = reactive({ keyword: '', status: '' });

const dialogOpen = ref(false);
const dialogMode = ref('');
const dialogSaving = ref(false);
const dialogError = ref('');
const current = ref(null);
const admitForm = reactive({ id: null, remark: '' });
const finishForm = reactive(emptyFinish());
const calibrateForm = reactive(emptyCalibration());
const sampleForm = reactive({});
const taskForm = reactive({});

const tabs = computed(() =>
  [
    { key: 'sample', label: '样品与承认', visible: auth.hasPermission('lab:sample:list') },
    { key: 'task', label: '测试任务', visible: auth.hasPermission('lab:task:list') },
    { key: 'equipment', label: '设备与量具', visible: auth.hasPermission('lab:equip:list') }
  ].filter((item) => item.visible)
);

const samplePages = computed(() => Math.max(1, Math.ceil(sampleTotal.value / pageSize)));
const taskPages = computed(() => Math.max(1, Math.ceil(taskTotal.value / pageSize)));
const equipmentPages = computed(() => Math.max(1, Math.ceil(equipmentTotal.value / pageSize)));
const pendingSamples = computed(() => samples.value.filter((row) => Number(row.status) < 3).length);
const openTasks = computed(() => tasks.value.filter((row) => Number(row.status) < 3).length);
const dueEquipment = computed(
  () => equipment.value.filter((row) => ['OVERDUE', 'DUE_SOON'].includes(row.due_status)).length
);
const dialogTitle = computed(() => {
  if (dialogMode.value === 'receive') return '登记样品';
  if (dialogMode.value === 'schedule') return `创建测试任务 · ${current.value?.sample_no || ''}`;
  if (dialogMode.value === 'admit') return `样品承认 · ${current.value?.sample_no || ''}`;
  if (dialogMode.value === 'finish') return `录入测试结果 · ${current.value?.task_no || ''}`;
  return `设备校准 · ${current.value?.equip_code || ''}`;
});

function localDate() {
  const date = new Date();
  const pad = (value) => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function emptyResult() {
  return { item_name: '', method: '', measured: '', requirement: '', judge: 1, remark: '' };
}

function emptyFinish() {
  return { id: null, conclusion: '', report_file_id: '', results: [emptyResult()] };
}

function emptyCalibration() {
  return { id: null, calibrate_date: localDate(), calibrate_cycle: 365 };
}

function sampleStatusClass(status) {
  const value = Number(status);
  return value === 4 ? 'closed' : value === 3 ? 'review' : value === 2 ? 'testing' : 'wait';
}

function taskStatusClass(status) {
  const value = Number(status);
  return value === 3 ? 'closed' : value === 2 ? 'review' : 'wait';
}

function dueClass(status) {
  return status === 'OVERDUE' ? 'bad' : status === 'DUE_SOON' ? 'warn' : status === 'NORMAL' ? 'closed' : 'muted-badge';
}

function dueText(row) {
  if (row.due_status === 'OVERDUE') return `逾期 ${Math.abs(Number(row.days_remaining || 0))} 天`;
  if (row.due_status === 'DUE_SOON') return `剩余 ${row.days_remaining} 天`;
  if (row.due_status === 'NORMAL') return `剩余 ${row.days_remaining} 天`;
  if (row.due_status === 'DISABLED') return '已停用';
  return '未设置周期';
}

async function loadSamples() {
  if (!auth.hasPermission('lab:sample:list')) return;
  try {
    const result = await labSampleApi.list({ page: samplePage.value, page_size: pageSize, ...sampleFilters });
    samples.value = result.list || [];
    sampleTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadTasks() {
  if (!auth.hasPermission('lab:task:list')) return;
  try {
    const result = await labTaskApi.list({ page: taskPage.value, page_size: pageSize, ...taskFilters });
    tasks.value = result.list || [];
    taskTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadEquipment() {
  if (!auth.hasPermission('lab:equip:list')) return;
  try {
    const result = await equipmentApi.list({ page: equipmentPage.value, page_size: pageSize, ...equipmentFilters });
    equipment.value = result.list || [];
    equipmentTotal.value = Number(result.total || 0);
  } catch (e) {
    error.value = e.message;
  }
}

async function loadAll() {
  loading.value = true;
  error.value = '';
  await Promise.all([loadSamples(), loadTasks(), loadEquipment()]);
  loading.value = false;
}

function searchSamples() {
  samplePage.value = 1;
  loadSamples();
}

function searchTasks() {
  taskPage.value = 1;
  loadTasks();
}

function searchEquipment() {
  equipmentPage.value = 1;
  loadEquipment();
}

function goPage(kind, target) {
  if (kind === 'sample') {
    if (target < 1 || target > samplePages.value) return;
    samplePage.value = target;
    loadSamples();
  } else if (kind === 'task') {
    if (target < 1 || target > taskPages.value) return;
    taskPage.value = target;
    loadTasks();
  } else {
    if (target < 1 || target > equipmentPages.value) return;
    equipmentPage.value = target;
    loadEquipment();
  }
}

function switchTab(tab) {
  if (!tabs.value.some((item) => item.key === tab)) return;
  activeTab.value = tab;
}

function resetDialog() {
  dialogError.value = '';
  current.value = null;
}

function openAdmit(row) {
  resetDialog();
  current.value = row;
  Object.assign(admitForm, { id: row.id, remark: row.remark || '' });
  dialogMode.value = 'admit';
  dialogOpen.value = true;
}

function openReceive() {
  resetDialog();
  Object.assign(sampleForm, {
    sample_no: '',
    product_id: '',
    sample_name: '',
    sample_type: 1,
    qty: '',
    received_date: localDate(),
    remark: ''
  });
  dialogMode.value = 'receive';
  dialogOpen.value = true;
}

function openSchedule(row) {
  resetDialog();
  current.value = row;
  Object.assign(taskForm, {
    sample_id: row.id,
    task_no: '',
    test_type: '',
    plan_start: localDate(),
    plan_end: localDate(),
    standard_ref: '',
    test_condition: ''
  });
  dialogMode.value = 'schedule';
  dialogOpen.value = true;
}

async function searchSampleProducts(keyword) {
  const result = await baseDataApi.list('product', { page: 1, page_size: 30, status: 1, keyword });
  return (result.list || []).map((product) => ({
    id: product.id,
    label: `${product.product_name} · ${product.product_code}`
  }));
}

async function submitIntake() {
  dialogError.value = '';
  dialogSaving.value = true;
  try {
    if (dialogMode.value === 'receive') {
      await labSampleApi.create(sampleForm);
      uni.showToast({ title: '样品已登记', icon: 'success' });
    } else {
      await labTaskApi.create(taskForm);
      uni.showToast({ title: '测试任务已创建', icon: 'success' });
    }
    dialogOpen.value = false;
    await loadAll();
  } catch (exception) {
    dialogError.value = exception.message;
  } finally {
    dialogSaving.value = false;
  }
}

async function submitAdmit() {
  dialogError.value = '';
  dialogSaving.value = true;
  try {
    await labSampleApi.admit({ id: admitForm.id, remark: admitForm.remark });
    dialogOpen.value = false;
    uni.showToast({ title: '样品已承认', icon: 'success' });
    await loadSamples();
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

function openFinish(row) {
  resetDialog();
  current.value = row;
  Object.assign(finishForm, emptyFinish(), {
    id: row.id,
    conclusion: row.result_failed > 0 ? '测试完成，存在不合格项' : '测试完成，结果合格',
    results: row.results?.length
      ? row.results.map((result) => ({
          item_name: result.item_name || '',
          method: result.method || '',
          measured: result.measured || '',
          requirement: result.requirement || '',
          judge: Number(result.judge) || 1,
          remark: result.remark || ''
        }))
      : [emptyResult()]
  });
  dialogMode.value = 'finish';
  dialogOpen.value = true;
}

function addResult() {
  finishForm.results.push(emptyResult());
}

function removeResult(index) {
  if (finishForm.results.length <= 1) {
    uni.showToast({ title: '至少保留一条测试结果', icon: 'none' });
    return;
  }
  finishForm.results.splice(index, 1);
}

async function submitFinish() {
  dialogError.value = '';
  const results = finishForm.results.filter((row) => row.item_name.trim());
  if (!finishForm.conclusion.trim()) {
    dialogError.value = '请填写测试结论';
    return;
  }
  if (!results.length) {
    dialogError.value = '测试完成前至少需要一条有效测试结果';
    return;
  }
  dialogSaving.value = true;
  try {
    await labTaskApi.finish({
      id: finishForm.id,
      conclusion: finishForm.conclusion,
      report_file_id: finishForm.report_file_id ? Number(finishForm.report_file_id) : null,
      results: results.map((row) => ({
        item_name: row.item_name,
        method: row.method,
        measured: row.measured,
        requirement: row.requirement,
        judge: Number(row.judge),
        remark: row.remark
      }))
    });
    dialogOpen.value = false;
    uni.showToast({ title: '测试任务已完成', icon: 'success' });
    await Promise.all([loadTasks(), loadSamples()]);
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

function openCalibrate(row) {
  resetDialog();
  current.value = row;
  Object.assign(calibrateForm, {
    id: row.id,
    calibrate_date: localDate(),
    calibrate_cycle: Number(row.calibrate_cycle) || 365
  });
  dialogMode.value = 'calibrate';
  dialogOpen.value = true;
}

async function submitCalibrate() {
  dialogError.value = '';
  const cycle = Number(calibrateForm.calibrate_cycle);
  if (!calibrateForm.calibrate_date || cycle < 1 || cycle > 3650) {
    dialogError.value = '请填写校准日期，周期必须为 1-3650 天';
    return;
  }
  dialogSaving.value = true;
  try {
    await equipmentApi.calibrate({
      id: calibrateForm.id,
      calibrate_date: calibrateForm.calibrate_date,
      calibrate_cycle: cycle
    });
    dialogOpen.value = false;
    uni.showToast({ title: '校准记录已登记', icon: 'success' });
    await loadEquipment();
  } catch (e) {
    dialogError.value = e.message;
  } finally {
    dialogSaving.value = false;
  }
}

let requestedTab;
onLoad((options) => {
  requestedTab = options?.tab;
});

async function initializePage() {
  if (!tabs.value.length) {
    error.value = '当前角色没有实验室测试相关访问权限';
    return;
  }
  activeTab.value = tabs.value.some((item) => item.key === requestedTab) ? requestedTab : tabs.value[0].key;
  await loadAll();
}
</script>

<template>
  <AppShell class="lab-workspace quality-detail" @ready="initializePage">
    <view class="module-head">
      <view>
        <view class="eyebrow">LAB QUALIFICATION</view>
        <view class="module-title">实验室测试与样品承认</view>
        <view class="module-sub">覆盖样品接收、测试结果、承认放行与设备量具校准闭环</view>
      </view>
      <view class="head-stats">
        <view class="head-stat"
          ><text class="stat-number">{{ pendingSamples }}</text
          ><text class="stat-label">本页待完成样品</text></view
        >
        <view class="head-stat"
          ><text class="stat-number">{{ openTasks }}</text
          ><text class="stat-label">本页待完成测试</text></view
        >
        <view class="head-stat"
          ><text class="stat-number">{{ dueEquipment }}</text
          ><text class="stat-label">本页校准预警</text></view
        >
      </view>
    </view>

    <view class="tabs">
      <view
        v-for="tab in tabs"
        :key="tab.key"
        class="tab"
        :class="{ active: activeTab === tab.key }"
        @click="switchTab(tab.key)"
        >{{ tab.label }}</view
      >
    </view>
    <view v-if="error" class="error">{{ error }}</view>

    <view v-if="activeTab === 'sample'" class="tab-panel">
      <view class="panel toolbar-panel">
        <view class="filter-grid">
          <label class="field wide-field"
            ><text>关键字</text
            ><input v-model="sampleFilters.keyword" placeholder="样品编号、名称或备注" @confirm="searchSamples"
          /></label>
          <label class="field"
            ><text>样品类型</text
            ><select v-model="sampleFilters.sample_type">
              <option value="">全部</option>
              <option value="1">承认</option>
              <option value="2">测试</option>
            </select></label
          >
          <label class="field"
            ><text>状态</text
            ><select v-model="sampleFilters.status">
              <option value="">全部</option>
              <option value="1">待检</option>
              <option value="2">测试中</option>
              <option value="3">已完成</option>
              <option value="4">已承认</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions"
          ><button class="secondary" @click="searchSamples">查询</button
          ><button v-if="auth.hasPermission('lab:sample:create')" class="primary" @click="openReceive">登记样品</button
          ><button class="secondary" :disabled="loading" @click="loadAll">刷新</button></view
        >
      </view>
      <view class="panel table-panel">
        <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动">
          <table class="data-table sample-table">
            <thead>
              <tr>
                <th>样品</th>
                <th>产品</th>
                <th>来源</th>
                <th>类型</th>
                <th>接收 / 数量</th>
                <th>状态</th>
                <th>备注</th>
                <th class="workspace-row-operations">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in samples" :key="row.id">
                <td>
                  <view class="strong">{{ row.sample_no }}</view><view class="sub">{{ row.sample_name || '-' }}</view>
                </td>
                <td>
                  <view>{{ row.product_name || '-' }}</view><view class="sub">{{
                    row.product_code || '未关联产品'
                  }}</view>
                </td>
                <td>{{ row.source_name || row.source_type || '-' }}</td>
                <td>
                  <span class="badge" :class="Number(row.sample_type) === 1 ? 'review' : ''">{{
                    row.sample_type_name
                  }}</span>
                </td>
                <td>
                  <view>{{ row.received_date || '-' }}</view><view class="sub">数量 {{ row.qty || '-' }}</view>
                </td>
                <td>
                  <span class="badge" :class="sampleStatusClass(row.status)">{{ row.status_name }}</span>
                </td>
                <td class="remark-cell">{{ row.remark || '-' }}</td>
                <td class="actions">
                  <button
                    v-if="auth.hasPermission('lab:sample:admit') && row.can_admit"
                    class="small primary"
                    @click="openAdmit(row)"
                  >
                    样品承认</button
                  ><button
                    v-else-if="auth.hasPermission('lab:task:create') && [1, 2].includes(Number(row.status))"
                    class="small primary"
                    @click="openSchedule(row)"
                  >
                    创建测试任务</button
                  ><span v-else class="muted">无需操作</span>
                </td>
              </tr>
              <tr v-if="!samples.length">
                <td colspan="8" class="empty">{{ loading ? '正在加载' : '暂无样品数据' }}</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager"
          ><text>第 {{ samplePage }} / {{ samplePages }} 页，共 {{ sampleTotal }} 条</text
          ><view class="pager-actions"
            ><button class="secondary small" :disabled="samplePage <= 1" @click="goPage('sample', samplePage - 1)">
              上一页</button
            ><button
              class="secondary small"
              :disabled="samplePage >= samplePages"
              @click="goPage('sample', samplePage + 1)"
            >
              下一页
            </button></view
          ></view
        >
      </view>
    </view>

    <view v-if="activeTab === 'task'" class="tab-panel">
      <view class="panel toolbar-panel">
        <view class="filter-grid">
          <label class="field wide-field"
            ><text>关键字</text
            ><input v-model="taskFilters.keyword" placeholder="任务号、标准、条件或结论" @confirm="searchTasks"
          /></label>
          <label class="field"
            ><text>测试类型</text><input v-model="taskFilters.test_type" placeholder="可靠性 / 功能 / 尺寸 / 材料"
          /></label>
          <label class="field"
            ><text>状态</text
            ><select v-model="taskFilters.status">
              <option value="">全部</option>
              <option value="1">待测</option>
              <option value="2">测试中</option>
              <option value="3">已完成</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions"
          ><button class="secondary" @click="searchTasks">查询</button
          ><button class="secondary" :disabled="loading" @click="loadAll">刷新</button></view
        >
      </view>
      <view class="panel table-panel">
        <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动">
          <table class="data-table task-table">
            <thead>
              <tr>
                <th>测试任务</th>
                <th>样品 / 产品</th>
                <th>标准与条件</th>
                <th>计划日期</th>
                <th>测试员</th>
                <th>结果</th>
                <th>状态</th>
                <th class="workspace-row-operations">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in tasks" :key="row.id">
                <td>
                  <view class="strong">{{ row.task_no }}</view><view class="sub">{{ row.test_type || '-' }}</view>
                </td>
                <td>
                  <view>{{ row.sample_no || '-' }}</view><view class="sub">{{
                    row.product_name || row.sample_name || '-'
                  }}</view>
                </td>
                <td class="wide-cell">
                  <view>{{ row.standard_ref || '未指定标准' }}</view><view class="sub">{{
                    row.test_condition || '未填写测试条件'
                  }}</view>
                </td>
                <td>
                  <view>{{ row.plan_start || '-' }}</view><view class="sub">至 {{ row.plan_end || '-' }}</view>
                </td>
                <td>{{ row.tester_name || '-' }}</td>
                <td>
                  <view
                    >{{ row.result_total || 0 }} 项 ·
                    <text :class="row.result_failed ? 'danger-text' : 'success-text'"
                      >{{ row.result_failed || 0 }} 项不合格</text
                    ></view
                  ><view v-if="row.conclusion" class="sub">{{ row.conclusion }}</view>
                </td>
                <td>
                  <span class="badge" :class="taskStatusClass(row.status)">{{ row.status_name }}</span>
                </td>
                <td class="actions">
                  <button
                    v-if="auth.hasPermission('lab:task:finish') && row.can_finish"
                    class="small primary"
                    @click="openFinish(row)"
                  >
                    录入结果并完成</button
                  ><span v-else class="muted">已完成</span>
                </td>
              </tr>
              <tr v-if="!tasks.length">
                <td colspan="8" class="empty">{{ loading ? '正在加载' : '暂无测试任务' }}</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager"
          ><text>第 {{ taskPage }} / {{ taskPages }} 页，共 {{ taskTotal }} 条</text
          ><view class="pager-actions"
            ><button class="secondary small" :disabled="taskPage <= 1" @click="goPage('task', taskPage - 1)">
              上一页</button
            ><button class="secondary small" :disabled="taskPage >= taskPages" @click="goPage('task', taskPage + 1)">
              下一页
            </button></view
          ></view
        >
      </view>
    </view>

    <view v-if="activeTab === 'equipment'" class="tab-panel">
      <view class="panel toolbar-panel">
        <view class="filter-grid">
          <label class="field wide-field"
            ><text>关键字</text
            ><input
              v-model="equipmentFilters.keyword"
              placeholder="设备编号、名称、型号或位置"
              @confirm="searchEquipment"
          /></label>
          <label class="field"
            ><text>状态</text
            ><select v-model="equipmentFilters.status">
              <option value="">全部</option>
              <option value="1">正常</option>
              <option value="2">待校准</option>
              <option value="3">停用</option>
            </select></label
          >
        </view>
        <view class="toolbar-actions"
          ><button class="secondary" @click="searchEquipment">查询</button
          ><button class="secondary" :disabled="loading" @click="loadAll">刷新</button></view
        >
      </view>
      <view class="panel table-panel">
        <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动">
          <table class="data-table equipment-table">
            <thead>
              <tr>
                <th>设备 / 量具</th>
                <th>型号与位置</th>
                <th>校准周期</th>
                <th>上次 / 下次校准</th>
                <th>校准提醒</th>
                <th>负责人</th>
                <th>状态</th>
                <th class="workspace-row-operations">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in equipment" :key="row.id">
                <td>
                  <view class="strong">{{ row.equip_code }}</view><view class="sub">{{ row.equip_name || '-' }}</view>
                </td>
                <td>
                  <view>{{ row.model || '-' }}</view><view class="sub">{{ row.location || '未设置位置' }}</view>
                </td>
                <td>{{ row.calibrate_cycle ? `${row.calibrate_cycle} 天` : '-' }}</td>
                <td>
                  <view>{{ row.last_calibrate_date || '-' }}</view><view class="sub">{{
                    row.next_calibrate_date || '未设置下次日期'
                  }}</view>
                </td>
                <td>
                  <span class="badge" :class="dueClass(row.due_status)">{{ dueText(row) }}</span>
                </td>
                <td>{{ row.owner_name || '-' }}</td>
                <td>
                  <span
                    class="badge"
                    :class="Number(row.status) === 1 ? 'closed' : Number(row.status) === 2 ? 'warn' : 'bad'"
                    >{{ row.status_name }}</span
                  >
                </td>
                <td class="actions">
                  <button
                    v-if="auth.hasPermission('lab:equip:calibrate') && row.can_calibrate"
                    class="small primary"
                    @click="openCalibrate(row)"
                  >
                    登记校准</button
                  ><span v-else class="muted">{{ Number(row.status) === 3 ? '已停用' : '无可用操作' }}</span>
                </td>
              </tr>
              <tr v-if="!equipment.length">
                <td colspan="8" class="empty">{{ loading ? '正在加载' : '暂无设备或量具数据' }}</td>
              </tr>
            </tbody>
          </table>
        </view>
        <view class="pager"
          ><text>第 {{ equipmentPage }} / {{ equipmentPages }} 页，共 {{ equipmentTotal }} 条</text
          ><view class="pager-actions"
            ><button
              class="secondary small"
              :disabled="equipmentPage <= 1"
              @click="goPage('equipment', equipmentPage - 1)"
            >
              上一页</button
            ><button
              class="secondary small"
              :disabled="equipmentPage >= equipmentPages"
              @click="goPage('equipment', equipmentPage + 1)"
            >
              下一页
            </button></view
          ></view
        >
      </view>
    </view>

    <view v-if="dialogOpen" class="modal-mask">
      <view class="modal-card workspace-dialog" :class="{ 'modal-wide': dialogMode === 'finish' }">
        <view class="modal-title">{{ dialogTitle }}</view><view class="workspace-dialog-body">
        <view v-if="dialogError" class="error">{{ dialogError }}</view>

        <view v-if="dialogMode === 'receive'" class="form-grid">
          <label class="form-field"
            ><text>样品编号</text><input v-model="sampleForm.sample_no" maxlength="64" placeholder="留空自动生成"
          /></label>
          <label class="form-field"
            ><text>样品名称 *</text><input v-model="sampleForm.sample_name" maxlength="128"
          /></label>
          <label class="form-field"
            ><text>样品类型 *</text
            ><select v-model="sampleForm.sample_type">
              <option :value="1">承认</option>
              <option :value="2">测试</option>
            </select></label
          >
          <label class="form-field"><text>数量 *</text><input v-model="sampleForm.qty" type="digit" /></label>
          <label class="form-field"
            ><text>接收日期 *</text><input v-model="sampleForm.received_date" type="date"
          /></label>
          <SearchableRecordSelect
            v-if="auth.hasPermission('base:product:list')"
            v-model="sampleForm.product_id"
            label="关联产品"
            placeholder="按产品名称或编码搜索"
            empty-label="不关联产品"
            :search="searchSampleProducts"
          />
          <label class="form-field full"
            ><text>备注</text><textarea v-model="sampleForm.remark" maxlength="255" />
          </label>
        </view>

        <view v-if="dialogMode === 'schedule'" class="form-grid">
          <label class="form-field"
            ><text>任务编号</text><input v-model="taskForm.task_no" maxlength="64" placeholder="留空自动生成"
          /></label>
          <label class="form-field"
            ><text>测试类型 *</text
            ><input v-model="taskForm.test_type" maxlength="32" placeholder="可靠性 / 功能 / 尺寸 / 材料"
          /></label>
          <label class="form-field"><text>计划开始 *</text><input v-model="taskForm.plan_start" type="date" /></label>
          <label class="form-field"><text>计划结束 *</text><input v-model="taskForm.plan_end" type="date" /></label>
          <label class="form-field"
            ><text>依据标准</text><input v-model="taskForm.standard_ref" maxlength="128"
          /></label>
          <label class="form-field"
            ><text>测试条件</text><input v-model="taskForm.test_condition" maxlength="255"
          /></label>
        </view>

        <view v-if="dialogMode === 'admit'" class="form-grid">
          <view class="flow-note full">样品状态为“已完成”且类型为“承认”时，方可执行承认并关闭放行流程。</view>
          <label class="form-field full"
            ><text>承认备注</text><textarea v-model="admitForm.remark" placeholder="填写承认结论、适用条件或限制说明" />
          </label>
        </view>

        <view v-if="dialogMode === 'finish'" class="finish-form">
          <view class="form-grid">
            <label class="form-field full"
              ><text>测试结论 *</text><input v-model="finishForm.conclusion" placeholder="例如：测试完成，结果合格"
            /></label>
            <label class="form-field"
              ><text>报告附件 ID</text><input v-model="finishForm.report_file_id" placeholder="可选，已上传附件 ID"
            /></label>
          </view>
          <view class="result-heading"
            ><text>测试结果 *</text><button class="secondary small" @click="addResult">添加结果项</button></view
          >
          <view v-for="(result, index) in finishForm.results" :key="index" class="result-card">
            <view class="result-index">结果项 {{ index + 1 }}</view>
            <view class="result-grid">
              <label class="form-field"
                ><text>测试项 *</text><input v-model="result.item_name" placeholder="例如：外观、尺寸、功能"
              /></label>
              <label class="form-field"
                ><text>测试方法</text><input v-model="result.method" placeholder="标准或测试方法"
              /></label>
              <label class="form-field"
                ><text>测试要求</text><input v-model="result.requirement" placeholder="接受标准"
              /></label>
              <label class="form-field"
                ><text>实测值</text><input v-model="result.measured" placeholder="实际测量或观察结果"
              /></label>
              <label class="form-field"
                ><text>判定</text
                ><select v-model="result.judge">
                  <option :value="1">合格</option>
                  <option :value="2">不合格</option>
                </select></label
              >
              <label class="form-field"><text>备注</text><input v-model="result.remark" placeholder="可选" /></label>
            </view>
            <button class="text-danger" :disabled="finishForm.results.length <= 1" @click="removeResult(index)">
              删除此项
            </button>
          </view>
        </view>

        <view v-if="dialogMode === 'calibrate'" class="form-grid">
          <view class="flow-note full">保存后设备状态恢复为“正常”，并按校准日期和周期自动计算下次校准日期。</view>
          <label class="form-field"
            ><text>校准日期 *</text><input v-model="calibrateForm.calibrate_date" type="date"
          /></label>
          <label class="form-field"
            ><text>校准周期（天）*</text
            ><input v-model="calibrateForm.calibrate_cycle" type="number" min="1" max="3650"
          /></label>
        </view>

        </view><view class="modal-actions">
          <button class="secondary" :disabled="dialogSaving" @click="dialogOpen = false">取消</button>
          <button
            v-if="['receive', 'schedule'].includes(dialogMode)"
            class="primary"
            :disabled="dialogSaving"
            @click="submitIntake"
          >
            保存
          </button>
          <button v-if="dialogMode === 'admit'" class="primary" :disabled="dialogSaving" @click="submitAdmit">
            {{ dialogSaving ? '正在保存' : '确认承认' }}
          </button>
          <button v-if="dialogMode === 'finish'" class="primary" :disabled="dialogSaving" @click="submitFinish">
            {{ dialogSaving ? '正在提交' : '保存结果并完成' }}
          </button>
          <button v-if="dialogMode === 'calibrate'" class="primary" :disabled="dialogSaving" @click="submitCalibrate">
            {{ dialogSaving ? '正在保存' : '确认校准' }}
          </button>
        </view>
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.module-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 24px;
  padding: 24px;
  margin-bottom: 18px;
  border-radius: 16px;
  color: #fff;
  background: var(--qms-header-gradient);
}
.eyebrow {
  color: var(--qms-header-muted);
  font-size: 11px;
  letter-spacing: 1.6px;
}
.module-title {
  margin: 8px 0;
  font-size: 25px;
  font-weight: 750;
}
.module-sub {
  color: var(--qms-header-muted);
}
.head-stats {
  display: flex;
  gap: 12px;
}
.head-stat {
  min-width: 116px;
  padding: 12px 14px;
  border-radius: 11px;
  background: rgba(255, 255, 255, 0.1);
  text-align: right;
}
.stat-number {
  display: block;
  font-size: 26px;
  font-weight: 800;
}
.stat-label {
  color: var(--qms-header-muted);
  font-size: 11px;
}
.tabs {
  display: flex;
  gap: 8px;
  margin-bottom: 14px;
}
.tab {
  padding: 9px 16px;
  border-radius: 8px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  cursor: pointer;
}
.tab.active {
  background: var(--qms-primary);
  color: #fff;
  box-shadow: 0 5px 16px rgba(23, 105, 224, 0.2);
}
.panel {
  background: var(--qms-surface);
  border: 1px solid var(--qms-border);
  border-radius: var(--qms-radius);
}
.toolbar-panel {
  display: flex;
  gap: 16px;
  align-items: flex-end;
  padding: 16px;
  margin-bottom: 14px;
}
.filter-grid {
  flex: 1;
  display: grid;
  grid-template-columns: 2fr repeat(2, 1fr);
  gap: 12px;
}
.field,
.form-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  color: var(--qms-text-secondary);
  font-size: 12px;
}
.field input,
.field select,
.form-field input,
.form-field select,
.form-field textarea {
  width: 100%;
  box-sizing: border-box;
  border: 1px solid var(--qms-border-strong);
  border-radius: 7px;
  padding: 8px 9px;
  background: var(--qms-surface);
  color: var(--qms-heading);
}
.form-field > input,
.form-field > :deep(uni-input) {
  height: 36px;
}
.form-field > :deep(.uni-input-input) {
  padding-top: 0;
  padding-bottom: 0;
}
.toolbar-actions {
  display: flex;
  gap: 8px;
}
.table-panel {
  padding: 16px;
}
.table-wrap {
  overflow-x: auto;
}
.data-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.sample-table {
  min-width: 1180px;
}
.task-table {
  min-width: 1320px;
}
.equipment-table {
  min-width: 1240px;
}
.data-table th {
  padding: 10px;
  text-align: left;
  background: var(--qms-surface-muted);
  color: var(--qms-text-secondary);
  font-weight: 600;
  white-space: nowrap;
}
.data-table td {
  padding: 12px 10px;
  border-top: 1px solid var(--qms-border);
  vertical-align: top;
  color: var(--qms-text);
}
.strong {
  font-weight: 650;
  color: var(--qms-heading);
}
.sub {
  color: var(--qms-text-muted);
  font-size: 12px;
  margin-top: 3px;
}
.muted {
  color: var(--qms-text-muted);
  font-size: 12px;
}
.danger-text {
  color: var(--qms-danger);
}
.success-text {
  color: var(--qms-success);
}
.remark-cell {
  max-width: 220px;
}
.wide-cell {
  min-width: 180px;
}
.badge {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 12px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  white-space: nowrap;
}
.badge.wait {
  background: var(--qms-warning-soft);
  color: var(--qms-warning);
}
.badge.testing,
.badge.review {
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
}
.badge.closed {
  background: var(--qms-success-soft);
  color: var(--qms-success);
}
.badge.bad {
  background: var(--qms-danger-soft);
  color: var(--qms-danger);
}
.badge.warn {
  background: var(--qms-warning-soft);
  color: var(--qms-warning);
}
.badge.muted-badge {
  background: #eef1f6;
  color: #64748b;
}
.actions {
  min-width: 96px;
}
.empty {
  text-align: center;
  padding: 38px !important;
  color: #8893a4;
}
.pager {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding-top: 14px;
  color: var(--qms-text-secondary);
  font-size: 12px;
}
.pager-actions {
  display: flex;
  gap: 8px;
}
.error {
  padding: 11px 13px;
  margin-bottom: 12px;
  border-radius: 8px;
  background: var(--qms-danger-soft);
  color: var(--qms-danger);
}
.modal-mask {
  position: fixed;
  inset: 0;
  z-index: 50;
  background: rgba(8, 20, 35, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}
.modal-card {
  width: min(760px, 96vw);
  max-height: 92vh;
  overflow-y: auto;
  padding: 22px;
  border-radius: 14px;
  background: var(--qms-surface);
  box-shadow: 0 24px 80px rgba(8, 20, 35, 0.28);
}
.modal-wide {
  width: min(1040px, 97vw);
}
.modal-title {
  font-size: 19px;
  font-weight: 700;
  color: var(--qms-heading);
  margin-bottom: 14px;
}
.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}
.full {
  grid-column: 1 / -1;
}
.form-field textarea {
  min-height: 88px;
  resize: vertical;
}
.flow-note {
  padding: 10px 12px;
  border-radius: 8px;
  background: var(--qms-primary-soft);
  color: var(--qms-primary);
  font-size: 12px;
}
.finish-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.result-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 4px;
  font-weight: 700;
  color: var(--qms-heading);
}
.result-card {
  padding: 14px;
  border: 1px solid var(--qms-border);
  border-radius: 10px;
  background: var(--qms-surface-muted);
}
.result-index {
  margin-bottom: 10px;
  color: var(--qms-primary);
  font-size: 12px;
  font-weight: 700;
}
.result-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 12px;
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 20px;
}
button {
  border: 0;
  border-radius: 7px;
  padding: 9px 15px;
  cursor: pointer;
}
button.primary {
  color: #fff;
  background: var(--qms-primary);
}
button.secondary {
  color: var(--qms-primary);
  background: var(--qms-primary-soft);
}
button.small {
  padding: 6px 10px;
  font-size: 12px;
}
button.text-danger {
  align-self: flex-end;
  margin-top: 8px;
  padding: 4px 0;
  color: var(--qms-danger);
  background: transparent;
}
button:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
@media (max-width: 1100px) {
  .toolbar-panel {
    align-items: stretch;
    flex-direction: column;
  }
  .filter-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .wide-field {
    grid-column: 1 / -1;
  }
  .result-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}
@media (max-width: 760px) {
  .module-head {
    align-items: flex-start;
    flex-direction: column;
  }
  .head-stats {
    flex-wrap: wrap;
  }
  .head-stat {
    text-align: left;
  }
  .filter-grid,
  .form-grid,
  .result-grid {
    grid-template-columns: 1fr;
  }
  .full,
  .wide-field {
    grid-column: auto;
  }
  .tabs {
    overflow-x: auto;
  }
}
.lab-workspace .sample-table { min-width: 950px; }
.lab-workspace .task-table { min-width: 1080px; }
.lab-workspace .equipment-table { min-width: 1000px; }
.lab-workspace .result-card { border-inline-start: 3px solid var(--qms-primary); }
.lab-workspace .result-heading { flex-wrap: wrap; gap: 8px; }
</style>
