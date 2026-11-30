<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { deptApi, roleApi, userApi } from '../../../api/system';

const list = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const keyword = ref('');
const statusFilter = ref('');
const loading = ref(false);
const error = ref('');
const roles = ref([]);
const depts = ref([]);
const modal = ref(false);
const resetModal = ref(false);
const resetTarget = ref(null);
const form = reactive({
  id: 0,
  username: '',
  real_name: '',
  dept_id: '',
  phone: '',
  email: '',
  password: '',
  status: 1,
  role_ids: []
});
const resetForm = reactive({ password: '' });

const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
const flatDepts = computed(() => {
  const output = [];
  const walk = (nodes, level = 0) => {
    for (const node of nodes || []) {
      output.push({ ...node, label: `${'　'.repeat(level)}${node.dept_name}` });
      walk(node.children, level + 1);
    }
  };
  walk(depts.value);
  return output;
});

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const result = await userApi.list({
      page: page.value,
      page_size: pageSize.value,
      keyword: keyword.value,
      status: statusFilter.value
    });
    list.value = result.list || [];
    total.value = result.total || 0;
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
  }
}

async function changePage(delta) {
  const next = Math.min(Math.max(1, page.value + delta), totalPages.value);
  if (next === page.value) return;
  page.value = next;
  await load();
}

async function loadOptions() {
  const [roleResult, deptResult] = await Promise.all([
    roleApi.list({ page: 1, page_size: 100, status: 1 }),
    deptApi.tree()
  ]);
  roles.value = roleResult.list || [];
  depts.value = deptResult || [];
}

function openCreate() {
  Object.assign(form, {
    id: 0,
    username: '',
    real_name: '',
    dept_id: '',
    phone: '',
    email: '',
    password: '',
    status: 1,
    role_ids: []
  });
  modal.value = true;
}

async function openEdit(row) {
  try {
    const detail = await userApi.detail(row.id);
    Object.assign(form, {
      id: detail.id,
      username: detail.username,
      real_name: detail.real_name,
      dept_id: detail.dept_id || '',
      phone: detail.phone || '',
      email: detail.email || '',
      password: '',
      status: detail.status,
      role_ids: detail.role_ids || []
    });
    modal.value = true;
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

function toggleRole(id) {
  const index = form.role_ids.indexOf(id);
  if (index >= 0) form.role_ids.splice(index, 1);
  else form.role_ids.push(id);
}

async function save() {
  try {
    if (!form.role_ids.length) {
      uni.showToast({ title: '请至少分配一个角色', icon: 'none' });
      return;
    }
    const payload = { ...form, dept_id: form.dept_id || null };
    if (payload.id) delete payload.password;
    await userApi.save(payload);
    modal.value = false;
    uni.showToast({ title: '保存成功', icon: 'success' });
    await load();
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

function confirmDelete(row) {
  uni.showModal({
    title: '删除用户',
    content: `确认删除账号“${row.username}”吗？`,
    success: async ({ confirm }) => {
      if (!confirm) return;
      try {
        await userApi.remove(row.id);
        await load();
      } catch (err) {
        uni.showToast({ title: err.message, icon: 'none' });
      }
    }
  });
}

async function toggleStatus(row) {
  try {
    await userApi.status(row.id, row.status === 1 ? 0 : 1);
    await load();
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

function openReset(row) {
  resetTarget.value = row;
  resetForm.password = '';
  resetModal.value = true;
}

async function resetPassword() {
  try {
    await userApi.resetPassword(resetTarget.value.id, resetForm.password);
    resetModal.value = false;
    uni.showToast({ title: '密码已重置', icon: 'success' });
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

function search() {
  page.value = 1;
  load();
}

onMounted(async () => {
  try {
    await loadOptions();
  } catch (err) {
    error.value = err.message;
  }
  await load();
});
</script>

<template>
  <AppShell>
    <view class="page-card">
      <view class="toolbar">
        <input v-model="keyword" class="input" placeholder="账号 / 姓名 / 手机" @confirm="search" />
        <select v-model="statusFilter" class="select" @change="search">
          <option value="">全部状态</option>
          <option value="1">启用</option>
          <option value="0">停用</option>
        </select>
        <button class="secondary" @click="search">查询</button>
        <button v-perm="'system:user:save'" class="primary" @click="openCreate">新增用户</button>
        <view class="muted">共 {{ total }} 个账号</view>
      </view>
      <view v-if="error" class="error">{{ error }}</view>
      <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动">
        <table class="table">
          <thead>
            <tr>
              <th>账号</th>
              <th>姓名</th>
              <th>部门</th>
              <th>角色</th>
              <th>状态</th>
              <th>最后登录</th>
              <th class="workspace-row-operations">操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="7" class="muted">加载中...</td>
            </tr>
            <tr v-for="row in list" :key="row.id">
              <td>
                <strong>{{ row.username }}</strong><view class="muted">{{ row.phone || row.email || '-' }}</view>
              </td>
              <td>{{ row.real_name }}</td>
              <td>{{ row.dept_name || '-' }}</td>
              <td>
                <span v-for="role in row.roles" :key="role.id" class="tag role-tag">{{ role.role_name }}</span><span
                  v-if="!row.roles?.length"
                  class="muted"
                  >未分配</span
                >
              </td>
              <td>
                <span :class="['tag', row.status === 1 ? 'ok' : 'off']">{{ row.status === 1 ? '启用' : '停用' }}</span>
              </td>
              <td class="muted">{{ row.last_login_at || '从未登录' }}</td>
              <td>
                <view class="actions">
                  <button v-perm="'system:user:save'" class="small secondary" @click="openEdit(row)">编辑</button>
                  <button v-perm="'system:user:status'" class="small secondary" @click="toggleStatus(row)">
                    {{ row.status === 1 ? '停用' : '启用' }}
                  </button>
                  <button v-perm="'system:user:reset'" class="small secondary" @click="openReset(row)">重置密码</button>
                  <button v-perm="'system:user:delete'" class="small danger" @click="confirmDelete(row)">删除</button>
                </view>
              </td>
            </tr>
            <tr v-if="!loading && list.length === 0">
              <td colspan="7" class="muted">暂无数据</td>
            </tr>
          </tbody>
        </table>
      </view>
      <view class="pager"
        ><button class="secondary" :disabled="page <= 1" @click="changePage(-1)">上一页</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button class="secondary" :disabled="page >= totalPages" @click="changePage(1)">下一页</button></view
      >
    </view>

    <view v-if="modal" class="modal-mask">
      <view class="modal workspace-dialog">
        <view class="modal-title">{{ form.id ? '编辑用户' : '新增用户' }}</view><view class="workspace-dialog-body">
        <view class="form-grid">
          <view class="form-item"><label>登录账号</label><input v-model="form.username" class="input" /></view>
          <view class="form-item"><label>姓名</label><input v-model="form.real_name" class="input" /></view>
          <view class="form-item"
            ><label>部门</label
            ><select v-model="form.dept_id" class="select">
              <option value="">未分配</option>
              <option v-for="dept in flatDepts" :key="dept.id" :value="dept.id">{{ dept.label }}</option>
            </select></view
          >
          <view class="form-item"
            ><label>状态</label
            ><select v-model.number="form.status" class="select">
              <option :value="1">启用</option>
              <option :value="0">停用</option>
            </select></view
          >
          <view class="form-item"><label>手机</label><input v-model="form.phone" class="input" /></view>
          <view class="form-item"><label>邮箱</label><input v-model="form.email" class="input" /></view>
          <view v-if="!form.id" class="form-item"
            ><label>初始密码</label><input v-model="form.password" class="input" type="password"
          /></view>
          <view v-if="form.id" class="form-item"
            ><label>密码</label><view class="muted field-note">请使用“重置密码”操作修改</view></view
          >
        </view>
        <view class="form-item roles"
          ><label>分配角色</label
          ><view class="role-list"
            ><view
              v-for="role in roles"
              :key="role.id"
              :class="['role-option', form.role_ids.includes(role.id) && 'selected']"
              @click="toggleRole(role.id)"
              ><view class="role-name">{{ role.role_name }}</view
              ><view class="muted">{{ role.role_code }} · 范围 {{ role.data_scope }}</view></view
            ></view
          ></view
        >
        </view><view class="modal-actions"
          ><button class="secondary" @click="modal = false">取消</button
          ><button class="primary" @click="save">保存</button></view
        >
      </view>
    </view>

    <view v-if="resetModal" class="modal-mask">
      <view class="modal workspace-dialog small-modal">
        <view class="modal-title">重置密码</view><view class="workspace-dialog-body">
        <view class="muted">目标账号：{{ resetTarget?.username }}</view>
        <view class="form-item"
          ><label>新密码</label><input v-model="resetForm.password" class="input" type="password"
        /></view>
        </view><view class="modal-actions"
          ><button class="secondary" @click="resetModal = false">取消</button
          ><button class="primary" @click="resetPassword">确认重置</button></view
        >
      </view>
    </view>
  </AppShell>
</template>

<style scoped>
.modal-title {
  font-size: 19px;
  font-weight: 700;
  margin-bottom: 18px;
}
.small-modal {
  width: min(420px, 95vw);
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 22px;
}
.roles {
  margin-top: 16px;
}
.role-list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 9px;
}
.role-option {
  border: 1px solid #dbe3ee;
  border-radius: 9px;
  padding: 10px 12px;
  cursor: pointer;
}
.role-option.selected {
  border-color: #2778f2;
  background: #eef5ff;
}
.role-name {
  font-weight: 600;
  margin-bottom: 4px;
}
.role-tag {
  margin-right: 4px;
}
.ok {
  color: #168451;
  background: #e8f7ef;
}
.off {
  color: #a06520;
  background: #fff4df;
}
.small {
  padding: 5px 9px;
  font-size: 12px;
}
.field-note {
  height: 36px;
  display: flex;
  align-items: center;
}
.table td:nth-child(5) { max-width: 200px; white-space: normal; overflow-wrap: anywhere; }
.roles { padding: 12px; border: 1px solid var(--qms-border); border-radius: 8px; }
.role-option:focus-visible { outline: 2px solid var(--qms-primary); }
</style>
