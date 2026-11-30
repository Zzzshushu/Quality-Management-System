<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { ipqcApi } from '../../api/ipqc';
import { baseDataApi } from '../../api/base';

const FAI_SAVE_PERM = 'ipqc:fai:save';
const PATROL_SAVE_PERM = 'ipqc:patrol:save';
const STOP_SAVE_PERM = 'ipqc:stop:save';
const STOP_APPROVE_PERM = 'ipqc:stop:approve';
const STOP_RESUME_PERM = 'ipqc:stop:resume';

const activeTab = ref('tasks');
const tasks = ref([]);
const taskTotal = ref(0);
const taskPage = ref(1);
const taskPageSize = ref(20);
const taskFilters = reactive({ keyword: '', inspection_type: '', status: '' });
const taskError = ref('');
const taskSaving = ref(false);
const taskModal = ref(false);
const taskReadOnly = ref(false);
const currentTask = ref(null);
const taskResults = ref([]);
const taskForm = reactive(emptyTask());

const stops = ref([]);
const stopTotal = ref(0);
const stopPage = ref(1);
const stopPageSize = ref(20);
const stopFilters = reactive({ keyword: '', approve_status: '', status: '' });
const stopError = ref('');
const stopSaving = ref(false);
const stopModal = ref(false);
const stopForm = reactive(emptyStop());

const products = ref([]);
const processes = ref([]);
const taskPages = computed(() => Math.max(1, Math.ceil(taskTotal.value / taskPageSize.value)));
const stopPages = computed(() => Math.max(1, Math.ceil(stopTotal.value / stopPageSize.value)));
const pendingTaskCount = computed(() => tasks.value.filter((row) => Number(row.status) < 3).length);
const activeStopCount = computed(() => stops.value.filter((row) => Number(row.status) === 1).length);
const isTaskTab = computed(() => activeTab.value === 'tasks');

function localDate(offsetDays = 0) {
  const date = new Date();
  date.setDate(date.getDate() + offsetDays);
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function localDateTime(offsetMinutes = 0) {
  const date = new Date(Date.now() + offsetMinutes * 60000);
  const pad = (value) => String(value).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function emptyTask(type = 'FAI') {
  return {
    id: null,
    order_no: '',
    inspection_type: type,
    work_order_no: '',
    product_id: '',
    process_id: '',
    workshop: '',
    order_qty: '',
    inspect_date: localDate(),
    remark: ''
  };
}

function emptyStop() {
  return {
    workshop: '',
    product_id: '',
    process_id: '',
    reason: '',
    start_time: localDateTime(),
    handle_measure: ''
  };
}

function taskTypeText(type) {
  return type === 'FAI' ? '首件确认' : type === 'PATROL' ? '过程巡检' : type;
}

function taskStatusText(status) {
  return { 1: '待检', 2: '检验中', 3: '已完成', 4: '已关闭' }[Number(status)] || '-';
}

function resultText(result) {
  return { 1: '合格', 2: '不合格', 3: '让步' }[Number(result)] || '-';
}

function resultClass(result) {
  const value = Number(result);
  return value === 1 ? 'ok' : value === 2 ? 'bad' : value === 3 ? 'warn' : '';
}

function tabClass(value) {
  return activeTab.value === value ? 'active' : '';
}

function showTasks() {
  activeTab.value = 'tasks';
}

function showStops() {
  activeTab.value = 'stops';
}

function taskTypeClass(type) {
  return type === 'FAI' ? 'fai' : 'patrol';
}

function taskStatusClass(status) {
  return Number(status) === 3 ? 'ok' : '';
}

function approvalClass(status) {
  const value = Number(status);
  return value === 2 ? 'ok' : value === 3 ? 'bad' : '';
}

function stopStatusClass(status) {
  return Number(status) === 1 ? 'active' : 'recovered';
}

function taskModalTitle() {
  if (taskForm.id) return taskForm.order_no;
  return taskForm.inspection_type === 'FAI' ? '新建首件任务' : '新建巡检任务';
}

function approvalText(status) {
  return { 1: '待审批', 2: '已通过', 3: '已驳回' }[Number(status)] || '-';
}

function stopStatusText(status) {
  return { 1: '停线中', 2: '已恢复' }[Number(status)] || '-';
}

async function loadOptions() {
  const [productResult, processResult] = await Promise.all([
    baseDataApi.list('product', { page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('process', { page: 1, page_size: 100, status: 1 })
  ]);
  products.value = productResult.list || [];
  processes.value = processResult.list || [];
}

async function loadTasks() {
  taskError.value = '';
  try {
    const result = await ipqcApi.orders({
      page: taskPage.value,
      page_size: taskPageSize.value,
      ...taskFilters
    });
    tasks.value = result.list || [];
    taskTotal.value = result.total || 0;
  } catch (error) {
    taskError.value = error.message;
  }
}

async function loadStops() {
  stopError.value = '';
  try {
    const result = await ipqcApi.lineStops({
      page: stopPage.value,
      page_size: stopPageSize.value,
      ...stopFilters
    });
    stops.value = result.list || [];
    stopTotal.value = result.total || 0;
  } catch (error) {
    stopError.value = error.message;
  }
}

function openTaskCreate(type) {
  Object.assign(taskForm, emptyTask(type));
  taskResults.value = [];
  currentTask.value = null;
  taskReadOnly.value = false;
  taskError.value = '';
  taskModal.value = true;
}

function openTask(row) {
  currentTask.value = row;
  Object.assign(taskForm, {
    id: row.id,
    order_no: row.order_no,
    inspection_type: row.inspection_type,
    work_order_no: row.work_order_no || '',
    product_id: row.product_id || '',
    process_id: row.process_id || '',
    workshop: row.workshop || '',
    order_qty: row.order_qty || '',
    inspect_date: row.inspect_date || localDate(),
    remark: row.remark || ''
  });
  taskResults.value = (row.results || []).map((item) => ({
    standard_item_id: Number(item.standard_item_id),
    item_code: item.item_code,
    item_name: item.item_name,
    judge_type: Number(item.judge_type),
    lsl: item.lsl,
    usl: item.usl,
    target: item.target,
    sample_plan_code: item.sample_plan_code,
    ac: item.ac,
    re: item.re,
    measured_value: item.measured_value || '',
    qty_inspected: item.qty_inspected || '',
    qty_defect: item.qty_defect ?? '0',
    remark: item.remark || '',
    judge: item.judge
  }));
  taskReadOnly.value = Number(row.status) >= 3;
  taskError.value = '';
  taskModal.value = true;
}

function applyProcessWorkshop(target) {
  const process = processes.value.find((item) => Number(item.id) === Number(target.process_id));
  if (process?.workshop) target.workshop = process.workshop;
}

function taskPayload() {
  return {
    ...taskForm,
    id: taskForm.id || undefined,
    product_id: Number(taskForm.product_id),
    process_id: taskForm.process_id ? Number(taskForm.process_id) : undefined,
    order_qty: String(taskForm.order_qty)
  };
}

async function generateTask() {
  taskError.value = '';
  if (!taskForm.work_order_no || !taskForm.product_id || !taskForm.order_qty || !taskForm.workshop) {
    taskError.value = '请完整填写工单号、产品、数量和车间/产线';
    return;
  }
  taskSaving.value = true;
  try {
    const api = taskForm.inspection_type === 'FAI' ? ipqcApi.saveFirstArticle : ipqcApi.savePatrol;
    const saved = await api(taskPayload());
    currentTask.value = saved;
    taskForm.id = saved.id;
    taskForm.order_no = saved.order_no;
    taskResults.value = (saved.results || []).map((item) => ({
      standard_item_id: Number(item.standard_item_id),
      item_code: item.item_code,
      item_name: item.item_name,
      judge_type: Number(item.judge_type),
      lsl: item.lsl,
      usl: item.usl,
      target: item.target,
      sample_plan_code: item.sample_plan_code,
      ac: item.ac,
      re: item.re,
      measured_value: item.measured_value || '',
      qty_inspected: item.qty_inspected || '',
      qty_defect: item.qty_defect ?? '0',
      remark: item.remark || '',
      judge: item.judge
    }));
    await loadTasks();
    uni.showToast({ title: '巡检任务已生成', icon: 'success' });
  } catch (error) {
    taskError.value = error.message;
  } finally {
    taskSaving.value = false;
  }
}

async function submitTask() {
  taskError.value = '';
  for (const row of taskResults.value) {
    if (!row.qty_inspected || Number(row.qty_inspected) <= 0) {
      taskError.value = `${row.item_name || '检验项目'}的检验数量必须大于 0`;
      return;
    }
    if (row.judge_type === 1 && row.measured_value === '') {
      taskError.value = `${row.item_name || '计量项目'}必须录入实测值`;
      return;
    }
  }
  taskSaving.value = true;
  try {
    const api = taskForm.inspection_type === 'FAI' ? ipqcApi.saveFirstArticle : ipqcApi.savePatrol;
    const saved = await api({
      ...taskPayload(),
      id: taskForm.id,
      results: taskResults.value.map((row) => ({
        standard_item_id: row.standard_item_id,
        measured_value: row.measured_value,
        qty_inspected: String(row.qty_inspected),
        qty_defect: String(row.qty_defect || 0),
        remark: row.remark
      }))
    });
    taskModal.value = false;
    await loadTasks();
    uni.showToast({ title: resultText(saved.result), icon: 'success' });
  } catch (error) {
    taskError.value = error.message;
  } finally {
    taskSaving.value = false;
  }
}

function openStopCreate() {
  Object.assign(stopForm, emptyStop());
  stopError.value = '';
  stopModal.value = true;
}

async function createStop() {
  stopError.value = '';
  if (!stopForm.workshop || !stopForm.reason) {
    stopError.value = '请填写车间/产线和停线原因';
    return;
  }
  stopSaving.value = true;
  try {
    await ipqcApi.saveLineStop({
      ...stopForm,
      product_id: stopForm.product_id ? Number(stopForm.product_id) : undefined,
      process_id: stopForm.process_id ? Number(stopForm.process_id) : undefined,
      start_time: stopForm.start_time.replace('T', ' ') + ':00'
    });
    stopModal.value = false;
    await loadStops();
    uni.showToast({ title: '停线已发起', icon: 'success' });
  } catch (error) {
    stopError.value = error.message;
  } finally {
    stopSaving.value = false;
  }
}

function approveStop(row, decision) {
  const action = decision === 2 ? '通过' : '驳回';
  uni.showModal({
    title: `确认${action}停线`,
    content: `${row.stop_no} / ${row.reason}`,
    success: async (result) => {
      if (!result.confirm) return;
      try {
        await ipqcApi.approveLineStop({ id: row.id, approve_status: decision });
        await loadStops();
        uni.showToast({ title: `已${action}`, icon: 'success' });
      } catch (error) {
        uni.showToast({ title: error.message, icon: 'none' });
      }
    }
  });
}

function resumeStop(row) {
  uni.showModal({
    title: '确认恢复生产',
    content: `${row.stop_no} / ${row.workshop}`,
    success: async (result) => {
      if (!result.confirm) return;
      try {
        await ipqcApi.resumeLineStop({ id: row.id });
        await loadStops();
        uni.showToast({ title: '已恢复生产', icon: 'success' });
      } catch (error) {
        uni.showToast({ title: error.message, icon: 'none' });
      }
    }
  });
}

onMounted(async () => {
  await Promise.all([loadOptions(), loadTasks(), loadStops()]);
});
</script>
<template>
  <AppShell workspace-layout class="inspection-workspace"
    ><view class="module-head"
      ><view
        ><view class="eyebrow">M05 · IN-PROCESS QUALITY</view><view class="module-title">IPQC 制程巡检与停线</view
        ><view class="module-sub">按工单和产线执行首件确认、过程巡检、异常叫停与恢复审批</view></view
      ><view class="head-stats"
        ><view class="head-stat"
          ><text class="stat-number">{{ pendingTaskCount }}</text
          ><text class="stat-label">当前页待检</text></view
        ><view class="head-stat danger-stat"
          ><text class="stat-number">{{ activeStopCount }}</text
          ><text class="stat-label">当前页停线中</text></view
        ></view
      ></view
    ><view class="tabs"
      ><view class="tab" :class="tabClass('tasks')" @click="showTasks">首件与巡检任务</view
      ><view class="tab" :class="tabClass('stops')" @click="showStops">停线审批与恢复</view></view
    ><view v-if="isTaskTab" class="page-card"
      ><view class="toolbar"
        ><input
          v-model="taskFilters.keyword"
          class="input"
          placeholder="检验单号 / 工单号 / 产线"
          @confirm="
            taskPage = 1;
            loadTasks();
          "
        /><select
          v-model="taskFilters.inspection_type"
          class="select"
          @change="
            taskPage = 1;
            loadTasks();
          "
        >
          <option value="">全部类型</option>
          <option value="FAI">首件确认</option>
          <option value="PATROL">过程巡检</option></select
        ><select
          v-model="taskFilters.status"
          class="select"
          @change="
            taskPage = 1;
            loadTasks();
          "
        >
          <option value="">全部状态</option>
          <option value="1">待检</option>
          <option value="3">已完成</option></select
        ><button
          class="secondary"
          @click="
            taskPage = 1;
            loadTasks();
          "
        >
          查询</button
        ><button v-perm="FAI_SAVE_PERM" class="primary" @click="openTaskCreate('FAI')">新建首件任务</button
        ><button v-perm="PATROL_SAVE_PERM" class="patrol-button" @click="openTaskCreate('PATROL')">
          新建巡检任务
        </button></view
      ><view v-if="taskError" class="error">{{ taskError }}</view
      ><view class="table-wrap inspection-list" tabindex="0" role="region" aria-label="检验列表，可横向滚动"
        ><table class="table task-table">
          <thead>
            <tr>
              <th>检验单</th>
              <th>类型</th>
              <th>工单号</th>
              <th>产品 / 工序</th>
              <th>车间/产线</th>
              <th>数量</th>
              <th>状态</th>
              <th>结论</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in tasks" :key="row.id">
              <td>
                <view class="strong">{{ row.order_no }}</view><view class="sub"
                  >{{ row.inspect_date }} · {{ row.inspector_name || '-' }}</view
                >
              </td>
              <td>
                <span class="type-badge" :class="taskTypeClass(row.inspection_type)">{{
                  taskTypeText(row.inspection_type)
                }}</span>
              </td>
              <td class="strong">{{ row.work_order_no || '-' }}</td>
              <td>
                {{ row.product_code }} {{ row.product_name
                }}<view class="sub">{{ row.process_code || '-' }} {{ row.process_name || '' }}</view>
              </td>
              <td>{{ row.workshop || '-' }}</td>
              <td>
                {{ row.order_qty }}<view class="sub">抽检 {{ row.sample_qty }}</view>
              </td>
              <td>
                <span class="status-badge" :class="taskStatusClass(row.status)">{{ taskStatusText(row.status) }}</span>
              </td>
              <td>
                <span v-if="row.result" class="result-badge" :class="resultClass(row.result)">{{
                  resultText(row.result)
                }}</span><text v-else class="muted">待判定</text>
              </td>
              <td>
                <button class="small secondary" @click="openTask(row)">
                  {{ Number(row.status) < 3 ? '录入结果' : '查看' }}
                </button>
              </td>
            </tr>
            <tr v-if="!tasks.length">
              <td colspan="9" class="muted empty">暂无 IPQC 任务</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button
          class="secondary"
          :disabled="taskPage <= 1"
          @click="
            taskPage--;
            loadTasks();
          "
        >
          上一页</button
        ><text>{{ taskPage }} / {{ taskPages }}</text
        ><button
          class="secondary"
          :disabled="taskPage >= taskPages"
          @click="
            taskPage++;
            loadTasks();
          "
        >
          下一页
        </button></view
      ></view
    ><view v-else class="page-card"
      ><view class="toolbar"
        ><input
          v-model="stopFilters.keyword"
          class="input"
          placeholder="停线单号 / 产线 / 原因"
          @confirm="
            stopPage = 1;
            loadStops();
          "
        /><select
          v-model="stopFilters.approve_status"
          class="select"
          @change="
            stopPage = 1;
            loadStops();
          "
        >
          <option value="">全部审批</option>
          <option value="1">待审批</option>
          <option value="2">已通过</option>
          <option value="3">已驳回</option></select
        ><select
          v-model="stopFilters.status"
          class="select"
          @change="
            stopPage = 1;
            loadStops();
          "
        >
          <option value="">全部停线状态</option>
          <option value="1">停线中</option>
          <option value="2">已恢复</option></select
        ><button
          class="secondary"
          @click="
            stopPage = 1;
            loadStops();
          "
        >
          查询</button
        ><button v-perm="STOP_SAVE_PERM" class="danger-solid" @click="openStopCreate">发起停线</button></view
      ><view v-if="stopError" class="error">{{ stopError }}</view
      ><view class="table-wrap inspection-list" tabindex="0" role="region" aria-label="检验列表，可横向滚动"
        ><table class="table stop-table">
          <thead>
            <tr>
              <th>停线单</th>
              <th>车间/产线</th>
              <th>产品 / 工序</th>
              <th>原因与措施</th>
              <th>停线时间</th>
              <th>时长</th>
              <th>审批</th>
              <th>状态</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in stops" :key="row.id">
              <td>
                <view class="strong">{{ row.stop_no }}</view><view class="sub">{{ row.initiator_name || '-' }}</view>
              </td>
              <td>{{ row.workshop }}</td>
              <td>
                {{ row.product_code || '-' }} {{ row.product_name || ''
                }}<view class="sub">{{ row.process_code || '-' }} {{ row.process_name || '' }}</view>
              </td>
              <td class="reason-cell">
                {{ row.reason }}<view v-if="row.handle_measure" class="sub">措施：{{ row.handle_measure }}</view>
              </td>
              <td>
                {{ row.start_time }}<view v-if="row.resume_time" class="sub">恢复 {{ row.resume_time }}</view>
              </td>
              <td>{{ row.duration_min }} 分钟</td>
              <td>
                <span class="approval-badge" :class="approvalClass(row.approve_status)">{{
                  approvalText(row.approve_status)
                }}</span>
              </td>
              <td>
                <span class="stop-badge" :class="stopStatusClass(row.status)">{{ stopStatusText(row.status) }}</span>
              </td>
              <td class="actions">
                <template v-if="Number(row.approve_status) === 1 && Number(row.status) === 1"
                  ><button v-perm="STOP_APPROVE_PERM" class="small approve" @click="approveStop(row, 2)">通过</button
                  ><button v-perm="STOP_APPROVE_PERM" class="small reject" @click="approveStop(row, 3)">
                    驳回
                  </button></template
                ><button
                  v-if="Number(row.approve_status) === 2 && Number(row.status) === 1"
                  v-perm="STOP_RESUME_PERM"
                  class="small secondary"
                  @click="resumeStop(row)"
                >
                  恢复生产
                </button>
              </td>
            </tr>
            <tr v-if="!stops.length">
              <td colspan="9" class="muted empty">暂无停线记录</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button
          class="secondary"
          :disabled="stopPage <= 1"
          @click="
            stopPage--;
            loadStops();
          "
        >
          上一页</button
        ><text>{{ stopPage }} / {{ stopPages }}</text
        ><button
          class="secondary"
          :disabled="stopPage >= stopPages"
          @click="
            stopPage++;
            loadStops();
          "
        >
          下一页
        </button></view
      ></view
    ><view v-if="taskModal" class="modal-mask"
      ><view class="modal wide"
        ><view class="modal-title">{{ taskModalTitle() }}</view
        ><view class="inspection-form-body"><view v-if="taskForm.id" class="task-summary"
          ><span class="type-badge" :class="taskTypeClass(taskForm.inspection_type)">{{
            taskTypeText(taskForm.inspection_type)
          }}</span
          ><span>工单 {{ taskForm.work_order_no }}</span
          ><span>{{ taskForm.workshop }}</span
          ><span>送检 {{ taskForm.order_qty }}</span></view
        ><view class="form-grid"
          ><view class="form-item"
            ><label>工单号 *</label
            ><input
              v-model="taskForm.work_order_no"
              class="input"
              :disabled="taskReadOnly || !!taskForm.id"
              placeholder="新加工单号" /></view
          ><view class="form-item"
            ><label>检验日期</label
            ><input v-model="taskForm.inspect_date" class="input" type="date" :disabled="taskReadOnly" /></view
          ><view class="form-item"
            ><label>产品 *</label
            ><select v-model="taskForm.product_id" class="select" :disabled="taskReadOnly || !!taskForm.id">
              <option value="">选择产品</option>
              <option v-for="item in products" :key="item.id" :value="item.id">
                {{ item.product_code }} {{ item.product_name }}
              </option>
            </select></view
          ><view class="form-item"
            ><label>工序</label
            ><select
              v-model="taskForm.process_id"
              class="select"
              :disabled="taskReadOnly || !!taskForm.id"
              @change="applyProcessWorkshop(taskForm)"
            >
              <option value="">选择工序</option>
              <option v-for="item in processes" :key="item.id" :value="item.id">
                {{ item.process_code }} {{ item.process_name }}
              </option>
            </select></view
          ><view class="form-item"
            ><label>生产/送检数量 *</label
            ><input
              v-model="taskForm.order_qty"
              class="input"
              type="digit"
              :disabled="taskReadOnly || !!taskForm.id"
              placeholder="例如 100" /></view
          ><view class="form-item"
            ><label>车间/产线 *</label
            ><input
              v-model="taskForm.workshop"
              class="input"
              :disabled="taskReadOnly || !!taskForm.id"
              placeholder="选择工序后自动带入，也可手工填写" /></view
          ><view class="form-item full"
            ><label>备注</label><input v-model="taskForm.remark" class="input" :disabled="taskReadOnly" /></view></view
        ><view v-if="taskResults.length" class="result-section"
          ><view class="section-head"
            ><view class="section-title">SIP 检验明细</view
            ><text class="muted">系统按生效 SIP 自动带出，判定由服务端计算</text></view
          ><view class="table-wrap"
            ><table class="table result-table">
              <thead>
                <tr>
                  <th>检验项目</th>
                  <th>判定方式</th>
                  <th>规格 / 抽样</th>
                  <th>实测值</th>
                  <th>检验数量</th>
                  <th>不良数量</th>
                  <th>结果</th>
                  <th>备注</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in taskResults" :key="row.standard_item_id">
                  <td>
                    <view class="strong">{{ row.item_name }}</view><view class="sub">{{ row.item_code }}</view>
                  </td>
                  <td>{{ row.judge_type === 1 ? '计量' : '计数' }}</td>
                  <td>
                    <template v-if="row.judge_type === 1">{{ row.lsl || '-' }} ~ {{ row.usl || '-' }}</template
                    ><template v-else
                      >{{ row.sample_plan_code || '全检'
                      }}<view class="sub">Ac {{ row.ac ?? '-' }} / Re {{ row.re ?? '-' }}</view></template
                    >
                  </td>
                  <td>
                    <input
                      v-if="row.judge_type === 1"
                      v-model="row.measured_value"
                      class="input micro"
                      :disabled="taskReadOnly"
                      placeholder="实测值"
                    /><text v-else class="muted">按不良数</text>
                  </td>
                  <td>
                    <input v-model="row.qty_inspected" class="input micro" type="digit" :disabled="taskReadOnly" />
                  </td>
                  <td><input v-model="row.qty_defect" class="input micro" type="digit" :disabled="taskReadOnly" /></td>
                  <td>
                    <span v-if="row.judge" class="result-badge" :class="resultClass(row.judge)">{{
                      resultText(row.judge)
                    }}</span><text v-else class="muted">待判定</text>
                  </td>
                  <td><input v-model="row.remark" class="input note" :disabled="taskReadOnly" placeholder="可选" /></td>
                </tr>
              </tbody></table></view></view
        ><view v-if="taskError" class="error">{{ taskError }}</view
        ></view><view class="modal-actions"
          ><button class="secondary" @click="taskModal = false">{{ taskReadOnly ? '关闭' : '取消' }}</button
          ><button v-if="!taskForm.id" class="primary" :disabled="taskSaving" @click="generateTask">
            {{ taskSaving ? '生成中' : '生成巡检任务' }}</button
          ><button v-if="taskForm.id && !taskReadOnly" class="primary" :disabled="taskSaving" @click="submitTask">
            {{ taskSaving ? '判定中' : '提交检验并判定' }}
          </button></view
        ></view
      ></view
    ><view v-if="stopModal" class="modal-mask"
      ><view class="modal"
        ><view class="modal-title">发起停线</view
        ><view class="inspection-form-body"><view class="form-grid"
          ><view class="form-item"
            ><label>车间/产线 *</label
            ><input v-model="stopForm.workshop" class="input" placeholder="例如 SMT-A 线" /></view
          ><view class="form-item"
            ><label>停线时间</label><input v-model="stopForm.start_time" class="input" type="datetime-local" /></view
          ><view class="form-item"
            ><label>产品</label
            ><select v-model="stopForm.product_id" class="select">
              <option value="">选择产品</option>
              <option v-for="item in products" :key="item.id" :value="item.id">
                {{ item.product_code }} {{ item.product_name }}
              </option>
            </select></view
          ><view class="form-item"
            ><label>工序</label
            ><select v-model="stopForm.process_id" class="select" @change="applyProcessWorkshop(stopForm)">
              <option value="">选择工序</option>
              <option v-for="item in processes" :key="item.id" :value="item.id">
                {{ item.process_code }} {{ item.process_name }}
              </option>
            </select></view
          ><view class="form-item full"
            ><label>停线原因 *</label
            ><input v-model="stopForm.reason" class="input" placeholder="描述制程异常、风险与影响范围" /></view
          ><view class="form-item full"
            ><label>临时处理措施</label><input v-model="stopForm.handle_measure" class="input" /></view></view
        ><view v-if="stopError" class="error">{{ stopError }}</view
        ></view><view class="modal-actions"
          ><button class="secondary" @click="stopModal = false">取消</button
          ><button class="danger-solid" :disabled="stopSaving" @click="createStop">
            {{ stopSaving ? '提交中' : '确认发起停线' }}
          </button></view
        ></view
      ></view
    ></AppShell
  >
</template>
<style scoped>
.module-head {
  display: flex;
  justify-content: space-between;
  gap: 24px;
  align-items: center;
  margin-bottom: 18px;
  padding: 24px;
  border-radius: 16px;
  color: #fff;
  background: radial-gradient(circle at 78% 15%, #3f8fea 0, transparent 28%), linear-gradient(120deg, #10233f, #17549d);
}
.eyebrow {
  color: #9dc4f5;
  font-size: 11px;
  letter-spacing: 1.6px;
}
.module-title {
  margin: 8px 0;
  font-size: 25px;
  font-weight: 750;
}
.module-sub {
  color: #cee0f8;
}
.head-stats {
  display: flex;
  gap: 12px;
}
.head-stat {
  min-width: 108px;
  padding: 12px 14px;
  border-radius: 11px;
  background: rgba(255, 255, 255, 0.1);
  text-align: right;
}
.danger-stat {
  background: rgba(255, 116, 116, 0.16);
}
.stat-number {
  display: block;
  font-size: 26px;
  font-weight: 800;
}
.stat-label {
  color: #c8dcf5;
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
  background: #e7eef9;
  color: #52627a;
  cursor: pointer;
}
.tab.active {
  background: #1769e0;
  color: #fff;
  box-shadow: 0 5px 16px rgba(23, 105, 224, 0.22);
}
.patrol-button {
  background: #0f8a78;
  color: #fff;
  border-radius: 7px;
  padding: 8px 16px;
}
.danger-solid {
  background: #d43f4f;
  color: #fff;
  border-radius: 7px;
  padding: 8px 16px;
}
.table-wrap {
  overflow-x: auto;
}
.task-table {
  min-width: 1060px;
}
.stop-table {
  min-width: 1240px;
}
.strong {
  font-weight: 650;
}
.sub {
  color: #7a8699;
  font-size: 12px;
  margin-top: 3px;
}
.empty {
  text-align: center;
  padding: 38px;
}
.type-badge,
.status-badge,
.result-badge,
.approval-badge,
.stop-badge {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  font-size: 12px;
  background: #eef4ff;
  color: #1769e0;
  white-space: nowrap;
}
.type-badge.fai {
  background: #eef0ff;
  color: #5a5ad6;
}
.type-badge.patrol {
  background: #e7f8f5;
  color: #087f72;
}
.status-badge.ok,
.result-badge.ok,
.approval-badge.ok {
  background: #e8f8ef;
  color: #16864b;
}
.result-badge.bad,
.approval-badge.bad {
  background: #fff0f0;
  color: #d33b3b;
}
.result-badge.warn {
  background: #fff7e6;
  color: #b66a00;
}
.stop-badge.active {
  background: #fff0f0;
  color: #d33b3b;
}
.stop-badge.recovered {
  background: #eef1f5;
  color: #667085;
}
.small {
  padding: 5px 9px;
  font-size: 12px;
}
.approve {
  background: #e7f8ef;
  color: #16864b;
  border-radius: 6px;
  padding: 6px 10px;
}
.reject {
  background: #fff0f0;
  color: #d33b3b;
  border-radius: 6px;
  padding: 6px 10px;
}
.reason-cell {
  max-width: 250px;
}
.modal-title {
  font-size: 19px;
  font-weight: 700;
  margin-bottom: 18px;
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 22px;
}
.wide {
  width: min(1180px, 96vw);
}
.full {
  grid-column: 1 / -1;
}
.task-summary {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
  padding: 11px 13px;
  margin-bottom: 16px;
  border-radius: 8px;
  background: #f4f8ff;
  color: #50627f;
}
.result-section {
  margin-top: 20px;
  padding-top: 17px;
  border-top: 1px solid #edf0f5;
}
.section-head {
  display: flex;
  justify-content: space-between;
  gap: 15px;
  align-items: baseline;
  margin-bottom: 10px;
}
.section-title {
  font-size: 16px;
  font-weight: 700;
}
.result-table {
  min-width: 990px;
}
.micro {
  width: 96px;
  min-width: 96px;
}
.note {
  width: 140px;
  min-width: 140px;
}
@media (max-width: 760px) {
  .module-head {
    align-items: flex-start;
    flex-direction: column;
  }
  .head-stat {
    text-align: left;
  }
  .tabs {
    overflow-x: auto;
  }
  .section-head {
    align-items: flex-start;
    flex-direction: column;
  }
}
</style>

<style src="../../styles/inspection.css"></style>
