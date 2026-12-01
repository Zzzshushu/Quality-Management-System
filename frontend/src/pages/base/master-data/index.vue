<script setup>
import { computed, reactive, ref } from 'vue';
import { onLoad } from '@dcloudio/uni-app';
import AppShell from '../../../components/AppShell.vue';
import { baseDataApi, masterOptions } from '../../../api/base';

const type = ref('supplier');
const list = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const keyword = ref('');
const statusFilter = ref('');
const error = ref('');
const modal = ref(false);
const form = reactive({});
const suppliers = ref([]);
const customers = ref([]);
const currentTree = ref([]);

const meta = {
  supplier: {
    title: '供应商管理',
    code: 'supplier_code',
    name: 'supplier_name',
    deletePerm: 'base:supplier:delete',
    savePerm: 'base:supplier:save'
  },
  material: {
    title: '物料管理',
    code: 'material_code',
    name: 'material_name',
    deletePerm: 'base:material:delete',
    savePerm: 'base:material:save'
  },
  product: {
    title: '产品管理',
    code: 'product_code',
    name: 'product_name',
    deletePerm: 'base:product:delete',
    savePerm: 'base:product:save'
  },
  customer: {
    title: '客户管理',
    code: 'customer_code',
    name: 'customer_name',
    deletePerm: 'base:customer:delete',
    savePerm: 'base:customer:save'
  },
  process: {
    title: '工序管理',
    code: 'process_code',
    name: 'process_name',
    deletePerm: 'base:process:delete',
    savePerm: 'base:process:save'
  },
  defect: {
    title: '不良代码管理',
    code: 'defect_code',
    name: 'defect_name',
    deletePerm: 'base:defect:delete',
    savePerm: 'base:defect:save'
  }
};
const currentMeta = computed(() => meta[type.value]);
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
const fields = computed(() => {
  const commonStatus = [
    { value: 1, label: '启用' },
    { value: 0, label: '停用' }
  ];
  if (type.value === 'supplier')
    return [
      { key: 'supplier_code', label: '供应商编码', required: true },
      { key: 'supplier_name', label: '供应商名称', required: true },
      { key: 'short_name', label: '简称' },
      { key: 'category', label: '类别' },
      {
        key: 'grade',
        label: '等级',
        options: [
          { value: 'A', label: 'A' },
          { value: 'B', label: 'B' },
          { value: 'C', label: 'C' },
          { value: 'D', label: 'D' }
        ]
      },
      { key: 'contact', label: '联系人' },
      { key: 'phone', label: '电话' },
      { key: 'email', label: '邮箱' },
      { key: 'address', label: '地址' },
      { key: 'tax_no', label: '税号' },
      {
        key: 'status',
        label: '状态',
        options: [
          { value: 1, label: '合格' },
          { value: 2, label: '潜在' },
          { value: 3, label: '暂停' },
          { value: 4, label: '淘汰' }
        ]
      },
      { key: 'audit_date', label: '准入日期', inputType: 'date' },
      { key: 'remark', label: '备注' }
    ];
  if (type.value === 'material')
    return [
      { key: 'material_code', label: '物料编码', required: true },
      { key: 'material_name', label: '物料名称', required: true },
      { key: 'spec', label: '规格' },
      { key: 'unit', label: '单位' },
      { key: 'category', label: '类别' },
      {
        key: 'key_flag',
        label: '关键件',
        options: [
          { value: 0, label: '否' },
          { value: 1, label: '是' }
        ]
      },
      {
        key: 'supplier_id',
        label: '默认供应商',
        options: suppliers.value.map((item) => ({
          value: item.id,
          label: `${item.supplier_code} ${item.supplier_name}`
        }))
      },
      { key: 'risk_level', label: '风险等级', inputType: 'number', defaultValue: 1 },
      { key: 'status', label: '状态', options: commonStatus }
    ];
  if (type.value === 'product')
    return [
      { key: 'product_code', label: '产品编码', required: true },
      { key: 'product_name', label: '产品名称', required: true },
      { key: 'model', label: '型号' },
      { key: 'unit', label: '单位' },
      {
        key: 'customer_id',
        label: '客户',
        options: customers.value.map((item) => ({
          value: item.id,
          label: `${item.customer_code} ${item.customer_name}`
        }))
      },
      { key: 'status', label: '状态', options: commonStatus }
    ];
  if (type.value === 'customer')
    return [
      { key: 'customer_code', label: '客户编码', required: true },
      { key: 'customer_name', label: '客户名称', required: true },
      { key: 'contact', label: '联系人' },
      { key: 'phone', label: '电话' },
      { key: 'email', label: '邮箱' },
      { key: 'address', label: '地址' },
      { key: 'level', label: '等级' },
      { key: 'status', label: '状态', options: commonStatus }
    ];
  if (type.value === 'process')
    return [
      { key: 'process_code', label: '工序编码', required: true },
      { key: 'process_name', label: '工序名称', required: true },
      { key: 'workshop', label: '所属车间' },
      { key: 'seq', label: '工序顺序', inputType: 'number', defaultValue: 0 },
      {
        key: 'special_flag',
        label: '特殊过程',
        options: [
          { value: 0, label: '否' },
          { value: 1, label: '是' }
        ]
      },
      { key: 'status', label: '状态', options: commonStatus }
    ];
  const defectOptions = flattenTree(currentTree.value)
    .filter((item) => item.id !== form.id)
    .map((item) => ({ value: item.id, label: `${'　'.repeat(item.level)}${item.defect_code} ${item.defect_name}` }));
  return [
    { key: 'defect_code', label: '不良代码', required: true },
    { key: 'defect_name', label: '不良名称', required: true },
    { key: 'category', label: '类别' },
    { key: 'parent_id', label: '父级', options: [{ value: 0, label: '顶级' }].concat(defectOptions) },
    { key: 'status', label: '状态', options: commonStatus }
  ];
});
const columns = computed(() => {
  const codes = {
    supplier: ['supplier_code', 'supplier_name', 'grade', 'contact', 'status'],
    material: ['material_code', 'material_name', 'spec', 'supplier_name', 'status'],
    product: ['product_code', 'product_name', 'model', 'customer_name', 'status'],
    customer: ['customer_code', 'customer_name', 'contact', 'level', 'status'],
    process: ['process_code', 'process_name', 'workshop', 'seq', 'status'],
    defect: ['defect_code', 'defect_name', 'category', 'level', 'status']
  };
  return codes[type.value];
});
const displayList = computed(() => (type.value === 'defect' ? flattenTree(list.value) : list.value));

function flattenTree(nodes, level = 0) {
  const output = [];
  for (const node of nodes || []) {
    output.push({ ...node, level });
    if (node.children) output.push(...flattenTree(node.children, level + 1));
  }
  return output;
}

function label(key) {
  const map = {
    supplier_code: '供应商编码',
    supplier_name: '供应商名称',
    grade: '等级',
    contact: '联系人',
    status: '状态',
    material_code: '物料编码',
    material_name: '物料名称',
    spec: '规格',
    supplier_name: '供应商',
    product_code: '产品编码',
    product_name: '产品名称',
    model: '型号',
    customer_name: '客户',
    customer_code: '客户编码',
    customer_name: '客户名称',
    level: '层级',
    process_code: '工序编码',
    process_name: '工序名称',
    workshop: '车间',
    seq: '顺序',
    defect_code: '不良代码',
    defect_name: '不良名称',
    category: '类别'
  };
  return map[key] || key;
}
function statusText(value) {
  return { 0: '停用', 1: '启用', 2: '潜在', 3: '暂停', 4: '淘汰' }[value] || value;
}

async function loadOptions() {
  const tasks = [];
  if (type.value === 'material')
    tasks.push(
      masterOptions.suppliers().then((r) => {
        suppliers.value = r.list || [];
      })
    );
  if (type.value === 'product')
    tasks.push(
      masterOptions.customers().then((r) => {
        customers.value = r.list || [];
      })
    );
  await Promise.all(tasks);
}
async function load() {
  error.value = '';
  try {
    const result = await baseDataApi.list(type.value, {
      page: page.value,
      page_size: pageSize.value,
      keyword: keyword.value,
      status: statusFilter.value,
      tree: type.value === 'defect' ? 1 : 0
    });
    list.value = result.list || [];
    total.value = result.total || 0;
    if (type.value === 'defect') currentTree.value = result.list || [];
  } catch (err) {
    error.value = err.message;
  }
}

function changePage(delta) {
  const target = page.value + delta;
  if (target < 1 || target > totalPages.value) return;
  page.value = target;
  return load();
}

function resetPageAndLoad() {
  page.value = 1;
  return load();
}

function resetForm() {
  for (const key of Object.keys(form)) delete form[key];
  for (const field of fields.value)
    form[field.key] = field.options?.length ? field.options[0].value : (field.defaultValue ?? '');
  form.id = 0;
}
function openCreate() {
  resetForm();
  modal.value = true;
}
async function openEdit(row) {
  try {
    const detail = await baseDataApi.detail(type.value, row.id);
    resetForm();
    Object.assign(form, detail);
    modal.value = true;
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}
async function save() {
  try {
    await baseDataApi.save(type.value, { ...form });
    modal.value = false;
    await load();
    uni.showToast({ title: '保存成功', icon: 'success' });
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}
function remove(row) {
  uni.showModal({
    title: '删除数据',
    content: `确认删除“${row[currentMeta.value.name]}”吗？`,
    success: async ({ confirm }) => {
      if (!confirm) return;
      try {
        await baseDataApi.remove(type.value, row.id);
        await load();
      } catch (err) {
        uni.showToast({ title: err.message, icon: 'none' });
      }
    }
  });
}

onLoad(async (options) => {
  type.value = meta[options.type] ? options.type : 'supplier';
  await loadOptions();
  await load();
});
</script>
<template>
  <AppShell
    ><view class="page-card"
      ><view class="toolbar"
        ><view class="section-title">{{ currentMeta.title }}</view
        ><input
          v-model="keyword"
          class="input"
          placeholder="编码 / 名称 / 关键字"
          @confirm="resetPageAndLoad()"
        /><select
          v-model="statusFilter"
          class="select"
          @change="
            page = 1;
            load();
          "
        >
          <option value="">全部状态</option>
          <option value="1">启用/合格</option>
          <option value="0">停用</option>
          <option value="2">潜在</option>
          <option value="3">暂停</option>
          <option value="4">淘汰</option></select
        ><button class="secondary" @click="resetPageAndLoad()">查询</button
        ><button v-perm="currentMeta.savePerm" class="primary" @click="openCreate">
          新增{{ currentMeta.title.replace('管理', '') }}</button
        ><view class="muted">共 {{ total }} 条</view></view
      ><view v-if="error" class="error">{{ error }}</view
      ><view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th v-for="key in columns" :key="key">{{ label(key) }}</th>
              <th class="workspace-row-operations">操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in displayList" :key="row.id">
              <td v-for="key in columns" :key="key">
                <span v-if="key === 'status'" :class="['tag', row.status === 1 ? 'ok' : 'off']">{{
                  statusText(row.status)
                }}</span><span v-else>{{ row[key] ?? '-' }}</span>
              </td>
              <td>
                <view class="actions"
                  ><button v-perm="currentMeta.savePerm" class="small secondary" @click="openEdit(row)">编辑</button
                  ><button v-perm="currentMeta.deletePerm" class="small danger" @click="remove(row)">删除</button></view
                >
              </td>
            </tr>
            <tr v-if="!displayList.length">
              <td :colspan="columns.length + 1" class="muted">暂无数据</td>
            </tr>
          </tbody>
        </table></view
      ><view v-if="type !== 'defect'" class="pager"
        ><button class="secondary" :disabled="page <= 1" @click="changePage(-1)">上一页</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button class="secondary" :disabled="page >= totalPages" @click="changePage(1)">下一页</button></view
      ></view
    ><view v-if="modal" class="modal-mask"
      ><view class="modal workspace-dialog"
        ><view class="modal-title">{{ form.id ? '编辑' : '新增' }}{{ currentMeta.title.replace('管理', '') }}</view
        ><view class="workspace-dialog-body"><view class="form-grid"
          ><view v-for="field in fields" :key="field.key" class="form-item"
            ><label>{{ field.label }}<span v-if="field.required" class="required">*</span></label
            ><select v-if="field.options" v-model.number="form[field.key]" class="select">
              <option v-for="option in field.options" :key="option.value" :value="option.value">
                {{ option.label }}
              </option></select
            ><input v-else v-model="form[field.key]" class="input" :type="field.inputType || 'text'" /></view></view
        ></view><view class="modal-actions"
          ><button class="secondary" @click="modal = false">取消</button
          ><button class="primary" @click="save">保存</button></view
        ></view
      ></view
    ></AppShell
  >
</template>
<style scoped>
.section-title {
  font-size: 18px;
  font-weight: 700;
  margin-right: auto;
}
.small {
  padding: 5px 9px;
  font-size: 12px;
}
.ok {
  color: #168451;
  background: #e8f7ef;
}
.off {
  color: #a06520;
  background: #fff4df;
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
.required {
  color: #c93333;
  margin-left: 3px;
}
.table td:nth-child(2) { min-width: 150px; white-space: normal; overflow-wrap: anywhere; }
.workspace-dialog .form-item { min-width: 0; }
</style>
