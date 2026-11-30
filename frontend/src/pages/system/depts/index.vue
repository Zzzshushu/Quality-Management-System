<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { deptApi } from '../../../api/system';

const tree = ref([]);
const loading = ref(false);
const error = ref('');
const modal = ref(false);
const form = reactive({ id: 0, parent_id: 0, dept_code: '', dept_name: '', leader: '', sort: 0, status: 1 });
const flat = computed(() => {
  const output = [];
  const walk = (nodes, level = 0) => {
    for (const node of nodes || []) {
      output.push({ ...node, level });
      walk(node.children, level + 1);
    }
  };
  walk(tree.value);
  return output;
});

async function load() {
  loading.value = true;
  error.value = '';
  try {
    tree.value = await deptApi.tree();
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

function openCreate(parent = null) {
  Object.assign(form, {
    id: 0,
    parent_id: parent?.id || 0,
    dept_code: '',
    dept_name: '',
    leader: '',
    sort: 0,
    status: 1
  });
  modal.value = true;
}

function openEdit(row) {
  Object.assign(form, {
    id: row.id,
    parent_id: row.parent_id || 0,
    dept_code: row.dept_code,
    dept_name: row.dept_name,
    leader: row.leader || '',
    sort: row.sort,
    status: row.status
  });
  modal.value = true;
}

async function save() {
  try {
    await deptApi.save({ ...form, parent_id: form.parent_id || 0 });
    modal.value = false;
    await load();
    uni.showToast({ title: '保存成功', icon: 'success' });
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

function remove(row) {
  uni.showModal({
    title: '删除部门',
    content: `确认删除“${row.dept_name}”吗？`,
    success: async ({ confirm }) => {
      if (!confirm) return;
      try {
        await deptApi.remove(row.id);
        await load();
      } catch (err) {
        uni.showToast({ title: err.message, icon: 'none' });
      }
    }
  });
}

onMounted(load);
</script>

<template>
  <AppShell>
    <view class="page-card">
      <view class="toolbar"
        ><view class="section-title">部门树</view
        ><button v-perm="'system:dept:save'" class="primary" @click="openCreate()">新增部门</button></view
      >
      <view v-if="error" class="error">{{ error }}</view>
      <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>部门</th>
              <th>编码</th>
              <th>负责人</th>
              <th>排序</th>
              <th>状态</th>
              <th class="workspace-row-operations">操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="6" class="muted">加载中...</td>
            </tr>
            <tr v-for="row in flat" :key="row.id">
              <td>
                <view :style="{ paddingLeft: `${row.level * 22}px` }"
                  ><strong>{{ row.dept_name }}</strong></view
                >
              </td>
              <td>{{ row.dept_code }}</td>
              <td>{{ row.leader || '-' }}</td>
              <td>{{ row.sort }}</td>
              <td>
                <span :class="['tag', row.status === 1 ? 'ok' : 'off']">{{ row.status === 1 ? '启用' : '停用' }}</span>
              </td>
              <td>
                <view class="actions"
                  ><button v-perm="'system:dept:save'" class="small secondary" @click="openCreate(row)">新增下级</button
                  ><button v-perm="'system:dept:save'" class="small secondary" @click="openEdit(row)">编辑</button
                  ><button v-perm="'system:dept:delete'" class="small danger" @click="remove(row)">删除</button></view
                >
              </td>
            </tr>
            <tr v-if="!loading && flat.length === 0">
              <td colspan="6" class="muted">暂无数据</td>
            </tr>
          </tbody>
        </table></view
      >
    </view>
    <view v-if="modal" class="modal-mask"
      ><view class="modal workspace-dialog">
        <view class="modal-title">{{ form.id ? '编辑部门' : '新增部门' }}</view><view class="workspace-dialog-body">
        <view class="form-grid">
          <view class="form-item"><label>部门编码</label><input v-model="form.dept_code" class="input" /></view>
          <view class="form-item"><label>部门名称</label><input v-model="form.dept_name" class="input" /></view>
          <view class="form-item"
            ><label>上级部门</label
            ><select v-model.number="form.parent_id" class="select">
              <option :value="0">顶级部门</option>
              <option v-for="dept in flat.filter((item) => item.id !== form.id)" :key="dept.id" :value="dept.id">
                {{ '　'.repeat(dept.level) }}{{ dept.dept_name }}
              </option>
            </select></view
          >
          <view class="form-item"><label>负责人</label><input v-model="form.leader" class="input" /></view>
          <view class="form-item"
            ><label>排序</label><input v-model.number="form.sort" class="input" type="number"
          /></view>
          <view class="form-item"
            ><label>状态</label
            ><select v-model.number="form.status" class="select">
              <option :value="1">启用</option>
              <option :value="0">停用</option>
            </select></view
          >
        </view>
        </view><view class="modal-actions"
          ><button class="secondary" @click="modal = false">取消</button
          ><button class="primary" @click="save">保存</button></view
        >
      </view></view
    >
  </AppShell>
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
.table td:first-child { min-width: 150px; }
.table td:nth-child(2) { color: var(--qms-text-secondary); }
</style>
