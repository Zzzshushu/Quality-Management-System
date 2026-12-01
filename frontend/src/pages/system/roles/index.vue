<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { roleApi } from '../../../api/system';
import { useAuthStore } from '../../../store/auth';

const auth = useAuthStore();
const list = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const keyword = ref('');
const loading = ref(false);
const error = ref('');
const modal = ref(false);
const grantModal = ref(false);
const grantTarget = ref(null);
const selectedPermissionIds = ref([]);
const form = reactive({ id: 0, role_code: '', role_name: '', data_scope: 1, sort: 0, status: 1, remark: '' });
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
const permissionFlat = computed(() => {
  const output = [];
  const walk = (nodes, level = 0) => {
    for (const node of nodes || []) {
      output.push({ ...node, level });
      walk(node.children, level + 1);
    }
  };
  walk(auth.menuTree);
  return output;
});

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const result = await roleApi.list({ page: page.value, page_size: pageSize.value, keyword: keyword.value });
    list.value = result.list || [];
    total.value = result.total || 0;
  } catch (err) {
    error.value = err.message;
  } finally {
    loading.value = false;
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

function openCreate() {
  Object.assign(form, { id: 0, role_code: '', role_name: '', data_scope: 1, sort: 0, status: 1, remark: '' });
  modal.value = true;
}

async function openEdit(row) {
  try {
    const detail = await roleApi.detail(row.id);
    Object.assign(form, detail);
    modal.value = true;
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

async function save() {
  try {
    await roleApi.save({ ...form });
    modal.value = false;
    uni.showToast({ title: '保存成功', icon: 'success' });
    await load();
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

function confirmDelete(row) {
  uni.showModal({
    title: '删除角色',
    content: `确认删除角色“${row.role_name}”吗？`,
    success: async ({ confirm }) => {
      if (!confirm) return;
      try {
        await roleApi.remove(row.id);
        await load();
      } catch (err) {
        uni.showToast({ title: err.message, icon: 'none' });
      }
    }
  });
}

async function openGrant(row) {
  try {
    const detail = await roleApi.detail(row.id);
    grantTarget.value = detail;
    selectedPermissionIds.value = (detail.permission_ids || []).map(Number);
    grantModal.value = true;
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

function togglePermission(id) {
  const index = selectedPermissionIds.value.indexOf(id);
  if (index >= 0) selectedPermissionIds.value.splice(index, 1);
  else selectedPermissionIds.value.push(id);
}

async function saveGrant() {
  try {
    await roleApi.grant(grantTarget.value.id, selectedPermissionIds.value);
    grantModal.value = false;
    uni.showToast({ title: '权限已更新', icon: 'success' });
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

onMounted(load);
</script>

<template>
  <AppShell>
    <view class="page-card">
      <view class="toolbar">
        <input v-model="keyword" class="input" placeholder="角色编码 / 名称" @confirm="resetPageAndLoad()" />
        <button class="secondary" @click="resetPageAndLoad()">查询</button>
        <button v-perm="'system:role:save'" class="primary" @click="openCreate">新增角色</button>
        <view class="muted">共 {{ total }} 个角色</view>
      </view>
      <view v-if="error" class="error">{{ error }}</view>
      <view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>角色</th>
              <th>编码</th>
              <th>数据范围</th>
              <th>用户数</th>
              <th>状态</th>
              <th>备注</th>
              <th class="workspace-row-operations">操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="7" class="muted">加载中...</td>
            </tr>
            <tr v-for="row in list" :key="row.id">
              <td>
                <strong>{{ row.role_name }}</strong>
              </td>
              <td>{{ row.role_code }}</td>
              <td>{{ ['全部', '本部门', '本部门及下级', '仅本人'][row.data_scope - 1] }}</td>
              <td>{{ row.user_count }}</td>
              <td>
                <span :class="['tag', row.status === 1 ? 'ok' : 'off']">{{ row.status === 1 ? '启用' : '停用' }}</span>
              </td>
              <td class="muted">{{ row.remark || '-' }}</td>
              <td>
                <view class="actions">
                  <button v-perm="'system:role:save'" class="small secondary" @click="openEdit(row)">编辑</button>
                  <button
                    v-if="row.role_code !== 'admin'"
                    v-perm="'system:role:grant'"
                    class="small secondary"
                    @click="openGrant(row)"
                  >
                    分配权限
                  </button>
                  <button
                    v-if="row.role_code !== 'admin'"
                    v-perm="'system:role:delete'"
                    class="small danger"
                    @click="confirmDelete(row)"
                  >
                    删除
                  </button>
                  <span v-if="row.role_code === 'admin'" class="muted">系统固定角色</span>
                </view>
              </td>
            </tr>
            <tr v-if="!loading && list.length === 0">
              <td colspan="7" class="muted">暂无数据</td>
            </tr>
          </tbody>
        </table></view
      >
      <view class="pager"
        ><button class="secondary" :disabled="page <= 1" @click="changePage(-1)">上一页</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button class="secondary" :disabled="page >= totalPages" @click="changePage(1)">下一页</button></view
      >
    </view>

    <view v-if="modal" class="modal-mask"
      ><view class="modal workspace-dialog">
        <view class="modal-title">{{ form.id ? '编辑角色' : '新增角色' }}</view><view class="workspace-dialog-body">
        <view class="form-grid">
          <view class="form-item"
            ><label>角色编码</label
            ><input v-model="form.role_code" class="input" :disabled="form.role_code === 'admin'"
          /></view>
          <view class="form-item"><label>角色名称</label><input v-model="form.role_name" class="input" /></view>
          <view class="form-item"
            ><label>数据范围</label
            ><select v-model.number="form.data_scope" class="select" :disabled="form.role_code === 'admin'">
              <option :value="1">全部</option>
              <option :value="2">本部门</option>
              <option :value="3">本部门及下级</option>
              <option :value="4">仅本人</option>
            </select></view
          >
          <view class="form-item"
            ><label>状态</label
            ><select v-model.number="form.status" class="select">
              <option :value="1">启用</option>
              <option :value="0">停用</option>
            </select></view
          >
          <view class="form-item"
            ><label>排序</label><input v-model.number="form.sort" class="input" type="number"
          /></view>
          <view class="form-item"><label>备注</label><input v-model="form.remark" class="input" /></view>
        </view>
        </view><view class="modal-actions"
          ><button class="secondary" @click="modal = false">取消</button
          ><button class="primary" @click="save">保存</button></view
        >
      </view></view
    >

    <view v-if="grantModal" class="modal-mask"
      ><view class="modal workspace-dialog grant-modal">
        <view class="modal-title">分配权限 · {{ grantTarget?.role_name }}</view><view class="workspace-dialog-body">
        <view class="permission-list">
          <view
            v-for="node in permissionFlat"
            :key="node.id"
            :class="['permission-item', selectedPermissionIds.includes(Number(node.id)) && 'selected']"
            :style="{ paddingLeft: `${14 + node.level * 18}px` }"
            @click="togglePermission(Number(node.id))"
          >
            <view class="check">{{ selectedPermissionIds.includes(Number(node.id)) ? '✓' : '' }}</view>
            <view
              ><view class="permission-name">{{ node.perm_name }}</view
              ><view class="muted">{{ node.perm_code }}</view></view
            >
            <span class="tag">{{ Number(node.perm_type) === 1 ? '菜单' : '操作' }}</span>
          </view>
        </view>
        </view><view class="modal-actions"
          ><button class="secondary" @click="grantModal = false">取消</button
          ><button class="primary" @click="saveGrant">保存权限</button></view
        >
      </view></view
    >
  </AppShell>
</template>

<style scoped>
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
.grant-modal {
  width: min(880px, 96vw);
}
.permission-list {
  max-height: 58vh;
  overflow: auto;
  border: 1px solid #e5eaf2;
  border-radius: 9px;
}
.permission-item {
  display: flex;
  gap: 10px;
  align-items: center;
  padding: 9px 12px;
  border-bottom: 1px solid #f0f3f7;
  cursor: pointer;
}
.permission-item.selected {
  background: #eef5ff;
}
.check {
  width: 18px;
  height: 18px;
  border: 1px solid #b8c4d8;
  border-radius: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #1769e0;
  font-weight: 700;
}
.permission-name {
  font-weight: 600;
}
.permission-item > view:nth-child(2) {
  flex: 1;
}
.grant-modal .workspace-dialog-body { background: var(--qms-surface-muted); }
.grant-modal .workspace-dialog-body > view + view { margin-top: 10px; }
.table td:nth-child(5) { font-variant-numeric: tabular-nums; }
</style>
