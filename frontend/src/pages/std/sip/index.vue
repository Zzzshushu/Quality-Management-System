<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { standardApi } from '../../../api/std';
import { baseDataApi } from '../../../api/base';

const list = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const error = ref('');
const saving = ref(false);
const modal = ref(false);
const detailModal = ref(false);
const currentDetail = ref(null);
const filters = reactive({ keyword: '', std_type: '', status: '' });
const items = ref([]);
const plans = ref([]);
const materials = ref([]);
const products = ref([]);
const processes = ref([]);
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
const form = reactive(emptyForm());

function emptyForm() {
  return {
    id: null,
    std_no: '',
    std_name: '',
    std_type: 1,
    target_id: '',
    version: 'V1.0',
    effective_date: '',
    remark: '',
    items: []
  };
}

function newItem() {
  return {
    item_id: '',
    seq: form.items.length + 1,
    lsl: '',
    usl: '',
    target: '',
    unit: '',
    sample_plan_id: '',
    judge_type: 1
  };
}

async function loadList() {
  error.value = '';
  try {
    const result = await standardApi.standards({ page: page.value, page_size: pageSize.value, ...filters });
    list.value = result.list || [];
    total.value = result.total || 0;
  } catch (e) {
    error.value = e.message;
  }
}
const targetOptions = computed(() => {
  if (Number(form.std_type) === 2) return products.value;
  if (Number(form.std_type) === 3) return processes.value;
  return materials.value;
});

function typeText(type) {
  return { 1: '物料', 2: '产品', 3: '工序' }[Number(type)] || '-';
}

function statusText(status) {
  return { 1: '草稿', 2: '生效', 3: '已作废' }[Number(status)] || '-';
}

async function loadOptions() {
  const [itemResult, planResult, materialResult, productResult, processResult] = await Promise.all([
    standardApi.inspectionItems({ page: 1, page_size: 100, status: 1 }),
    standardApi.samplingPlans({ page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('material', { page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('product', { page: 1, page_size: 100, status: 1 }),
    baseDataApi.list('process', { page: 1, page_size: 100, status: 1 })
  ]);
  items.value = itemResult.list || [];
  plans.value = planResult.list || [];
  materials.value = materialResult.list || [];
  products.value = productResult.list || [];
  processes.value = processResult.list || [];
}

onMounted(async () => {
  await Promise.all([loadList(), loadOptions()]);
});
function resetForm() {
  Object.assign(form, emptyForm());
  form.items.push(newItem());
}

function openCreate() {
  error.value = '';
  resetForm();
  modal.value = true;
}

async function openEdit(row) {
  if (Number(row.status) !== 1) {
    error.value = '只有草稿状态的 SIP 才可编辑';
    return;
  }
  try {
    const data = await standardApi.detail(row.id);
    Object.assign(form, {
      id: data.id,
      std_no: data.std_no,
      std_name: data.std_name,
      std_type: Number(data.std_type),
      target_id: Number(data.target_id),
      version: data.version,
      effective_date: data.effective_date || '',
      remark: data.remark || '',
      items: (data.items || []).map((item) => ({
        item_id: Number(item.item_id),
        seq: Number(item.seq),
        lsl: item.lsl || '',
        usl: item.usl || '',
        target: item.target || '',
        unit: item.unit || '',
        sample_plan_id: Number(item.sample_plan_id || 0) || '',
        judge_type: Number(item.judge_type)
      }))
    });
    modal.value = true;
  } catch (e) {
    error.value = e.message;
  }
}
function nullableNumber(value) {
  return value === '' || value === null || value === undefined ? null : Number(value);
}

function addItem() {
  form.items.push(newItem());
}

function removeItem(index) {
  form.items.splice(index, 1);
}

async function save() {
  error.value = '';
  if (!form.std_no || !form.std_name || !form.target_id) {
    error.value = 'SIP 编号、名称和检验对象不能为空';
    return;
  }
  if (!form.items.length || form.items.some((item) => !item.item_id)) {
    error.value = '至少添加一条检验项目';
    return;
  }
  saving.value = true;
  try {
    await standardApi.save({
      ...form,
      std_type: Number(form.std_type),
      target_id: Number(form.target_id),
      items: form.items.map((item) => ({
        ...item,
        item_id: Number(item.item_id),
        sample_plan_id: nullableNumber(item.sample_plan_id),
        judge_type: Number(item.judge_type)
      }))
    });
    modal.value = false;
    await loadList();
  } catch (e) {
    error.value = e.message;
  } finally {
    saving.value = false;
  }
}
async function viewDetail(row) {
  try {
    currentDetail.value = await standardApi.detail(row.id);
    detailModal.value = true;
  } catch (e) {
    error.value = e.message;
  }
}

function publish(row, status) {
  const action = status === 2 ? '发布' : '作废';
  uni.showModal({
    title: '操作确认',
    content: `确认${action} SIP ${row.std_no}？`,
    success: async (result) => {
      if (!result.confirm) return;
      try {
        await standardApi.publish({
          id: row.id,
          status,
          effective_date: status === 2 ? new Date().toISOString().slice(0, 10) : undefined
        });
        await loadList();
      } catch (e) {
        error.value = e.message;
      }
    }
  });
}
function targetLabel(option) {
  if (Number(form.std_type) === 2) return option.product_code + ' ' + option.product_name;
  if (Number(form.std_type) === 3) return option.process_code + ' ' + option.process_name;
  return option.material_code + ' ' + option.material_name;
}

function itemLabel(option) {
  return option.item_code + ' ' + option.item_name;
}

function planLabel(option) {
  return option.plan_code + ' AQL ' + option.aql;
}
</script>
<template>
  <AppShell class="sip-catalog quality-detail"
    ><view class="page-card"
      >
      <view class="catalog-heading">SIP 检验标准</view><view class="toolbar"
        ><input v-model="filters.keyword" class="input" placeholder="SIP 编号或名称" /><select
          v-model="filters.std_type"
          class="select"
        >
          <option value="">全部类型</option>
          <option value="1">物料</option>
          <option value="2">产品</option>
          <option value="3">工序</option></select
        ><select v-model="filters.status" class="select">
          <option value="">全部状态</option>
          <option value="1">草稿</option>
          <option value="2">生效</option>
          <option value="3">已作废</option></select
        ><button
          class="secondary"
          @click="
            page = 1;
            loadList();
          "
        >
          查询</button
        ><button v-perm="'std:sip:save'" class="primary" @click="openCreate">新建 SIP</button></view
      ><view v-if="error" class="error">{{ error }}</view
      ><view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>SIP 编号</th>
              <th>SIP 名称</th>
              <th>类型</th>
              <th>检验对象</th>
              <th>版本</th>
              <th>状态</th>
              <th>编制人</th>
              <th class="workspace-row-operations">操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td>{{ row.std_no }}</td>
              <td>{{ row.std_name }}</td>
              <td>{{ typeText(row.std_type) }}</td>
              <td>{{ row.target_name || '-' }}</td>
              <td>{{ row.version }}</td>
              <td><span class="catalog-status" :data-status="row.status">{{ statusText(row.status) }}</span></td>
              <td>{{ row.owner_name || '-' }}</td>
              <td>
                <view class="actions"
                  ><button class="small secondary" @click="viewDetail(row)">查看</button
                  ><button v-if="Number(row.status) === 1" class="small secondary" @click="openEdit(row)">编辑</button
                  ><button
                    v-if="Number(row.status) === 1"
                    v-perm="'std:sip:publish'"
                    class="small primary"
                    @click="publish(row, 2)"
                  >
                    发布</button
                  ><button
                    v-if="Number(row.status) === 2"
                    v-perm="'std:sip:publish'"
                    class="small danger"
                    @click="publish(row, 3)"
                  >
                    作废
                  </button></view
                >
              </td>
            </tr>
            <tr v-if="!list.length">
              <td colspan="8" class="muted">暂无数据</td>
            </tr>
          </tbody>
        </table></view
      ><view class="pager"
        ><button
          class="secondary"
          :disabled="page <= 1"
          @click="
            page--;
            loadList();
          "
        >
          上一页</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button
          class="secondary"
          :disabled="page >= totalPages"
          @click="
            page++;
            loadList();
          "
        >
          下一页
        </button></view
      ><view v-if="modal" class="modal-mask"
        ><view class="modal workspace-dialog wide"
          ><view class="modal-title">{{ form.id ? '编辑 SIP' : '新建 SIP' }}</view
          ><view class="workspace-dialog-body"><view class="form-grid"
            ><view class="form-item"><label>SIP 编号</label><input v-model="form.std_no" class="input" /></view
            ><view class="form-item"><label>SIP 名称</label><input v-model="form.std_name" class="input" /></view
            ><view class="form-item"
              ><label>类型</label
              ><select v-model="form.std_type" class="select">
                <option value="1">物料</option>
                <option value="2">产品</option>
                <option value="3">工序</option>
              </select></view
            ><view class="form-item"
              ><label>检验对象</label
              ><select v-model="form.target_id" class="select">
                <option value="">请选择检验对象</option>
                <option v-for="option in targetOptions" :key="option.id" :value="option.id">
                  {{ targetLabel(option) }}
                </option>
              </select></view
            ><view class="form-item"><label>版本</label><input v-model="form.version" class="input" /></view
            ><view class="form-item"
              ><label>生效日期</label><input v-model="form.effective_date" class="input" type="date" /></view
            ><view class="form-item full"><label>备注</label><input v-model="form.remark" class="input" /></view></view
          ><view class="section-head"
            ><view class="section-title">检验项目</view
            ><button class="small secondary" @click="addItem">添加项目</button></view
          ><view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
            ><table class="table item-table">
              <thead>
                <tr>
                  <th>序号</th>
                  <th>检验项目</th>
                  <th>抽样方案</th>
                  <th>规格下限(LSL)</th>
                  <th>规格上限(USL)</th>
                  <th>目标值</th>
                  <th>单位</th>
                  <th>判定方式</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(item, index) in form.items" :key="index">
                  <td>{{ index + 1 }}</td>
                  <td>
                    <select v-model="item.item_id" class="input mini">
                      <option value="">请选择</option>
                      <option v-for="option in items" :key="option.id" :value="option.id">
                        {{ itemLabel(option) }}
                      </option>
                    </select>
                  </td>
                  <td>
                    <select v-model="item.sample_plan_id" class="input mini">
                      <option value="">无</option>
                      <option v-for="option in plans" :key="option.id" :value="option.id">
                        {{ planLabel(option) }}
                      </option>
                    </select>
                  </td>
                  <td><input v-model="item.lsl" class="input mini" /></td>
                  <td><input v-model="item.usl" class="input mini" /></td>
                  <td><input v-model="item.target" class="input mini" /></td>
                  <td><input v-model="item.unit" class="input micro" /></td>
                  <td>
                    <select v-model="item.judge_type" class="input micro">
                      <option value="1">计量</option>
                      <option value="2">计数</option>
                    </select>
                  </td>
                  <td><button class="small danger" @click="removeItem(index)">删除</button></td>
                </tr>
              </tbody>
            </table></view
          ></view><view class="modal-actions"
            ><button class="secondary" @click="modal = false">取消</button
            ><button class="primary" :disabled="saving" @click="save">
              {{ saving ? '保存中...' : '保存草稿' }}
            </button></view
          ></view
        ></view
      ><view v-if="detailModal && currentDetail" class="modal-mask"
        ><view class="modal workspace-dialog wide"
          ><view class="modal-title">{{ currentDetail.std_no }} / {{ currentDetail.version }}</view
          ><view class="workspace-dialog-body"><view class="detail-meta"
            ><view><span class="muted">名称</span> {{ currentDetail.std_name }}</view
            ><view><span class="muted">类型</span> {{ typeText(currentDetail.std_type) }}</view
            ><view><span class="muted">检验对象</span> {{ currentDetail.target_name }}</view
            ><view><span class="muted">状态</span> {{ statusText(currentDetail.status) }}</view></view
          ><view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
            ><table class="table">
              <thead>
                <tr>
                  <th>检验项目</th>
                  <th>抽样方案</th>
                  <th>规格下限(LSL)</th>
                  <th>规格上限(USL)</th>
                  <th>目标值</th>
                  <th>判定方式</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in currentDetail.items" :key="item.id">
                  <td>{{ item.item_code }} {{ item.item_name }}</td>
                  <td>{{ item.sample_plan_code || '-' }}</td>
                  <td>{{ item.lsl || '-' }}</td>
                  <td>{{ item.usl || '-' }}</td>
                  <td>{{ item.target || '-' }}</td>
                  <td>{{ Number(item.judge_type) === 1 ? '计量' : '计数' }}</td>
                </tr>
              </tbody>
            </table></view
          ></view><view class="modal-actions"><button class="secondary" @click="detailModal = false">关闭</button></view></view
        ></view
      ></view
    ></AppShell
  >
</template>
<style scoped>
.wide {
  width: min(1180px, 96vw);
}
.full {
  grid-column: 1 / -1;
}
.section-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin: 20px 0 10px;
}
.section-title {
  font-size: 16px;
  font-weight: 700;
}
.item-table {
  min-width: 940px;
}
.mini {
  min-width: 120px;
  width: 140px;
}
.micro {
  min-width: 80px;
  width: 90px;
}
.small {
  padding: 5px 9px;
  font-size: 12px;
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
.detail-meta {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}
@media (max-width: 760px) {
  .detail-meta {
    grid-template-columns: 1fr 1fr;
  }
}
.sip-catalog .table td:nth-child(2) { min-width: 160px; overflow-wrap: anywhere; }
.sip-catalog .item-table td:first-child { min-width: 180px; }
.sip-catalog .workspace-dialog .section-head { border-top: 1px solid var(--qms-border); padding-top: 12px; }
.sip-catalog .workspace-dialog .workspace-list { max-height: none; }
</style>
