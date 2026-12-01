<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { codeRuleApi } from '../../../api/system';

const list = ref([]),
  total = ref(0),
  page = ref(1),
  pageSize = ref(20),
  keyword = ref(''),
  error = ref(''),
  modal = ref(false);
const form = reactive({ id: 0, rule_code: '', prefix: '', date_pattern: 'Ymd', seq_len: 4, reset_type: 1, remark: '' });
const totalPages = computed(() => Math.max(1, Math.ceil(total.value / pageSize.value)));
async function load() {
  try {
    const r = await codeRuleApi.list({ page: page.value, page_size: pageSize.value, keyword: keyword.value });
    list.value = r.list || [];
    total.value = r.total || 0;
  } catch (e) {
    error.value = e.message;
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
function open(row = null) {
  Object.assign(
    form,
    row
      ? {
          id: row.id,
          rule_code: row.rule_code,
          prefix: row.prefix,
          date_pattern: row.date_pattern,
          seq_len: row.seq_len,
          reset_type: row.reset_type,
          remark: row.remark || ''
        }
      : { id: 0, rule_code: '', prefix: '', date_pattern: 'Ymd', seq_len: 4, reset_type: 1, remark: '' }
  );
  modal.value = true;
}
async function save() {
  try {
    await codeRuleApi.save({ ...form });
    modal.value = false;
    await load();
    uni.showToast({ title: '保存成功', icon: 'success' });
  } catch (e) {
    uni.showToast({ title: e.message, icon: 'none' });
  }
}
function remove(row) {
  uni.showModal({
    title: '删除编码规则',
    content: `确认删除“${row.rule_code}”吗？`,
    success: async ({ confirm }) => {
      if (!confirm) return;
      try {
        await codeRuleApi.remove(row.id);
        await load();
      } catch (e) {
        uni.showToast({ title: e.message, icon: 'none' });
      }
    }
  });
}
onMounted(load);
</script>
<template>
  <AppShell
    ><view class="page-card"
      ><view class="toolbar"
        ><input
          v-model="keyword"
          class="input"
          placeholder="规则编码 / 前缀 / 备注"
          @confirm="resetPageAndLoad()"
        /><button class="secondary" @click="resetPageAndLoad()">查询</button
        ><button v-perm="'system:codeRule:save'" class="primary" @click="open()">新增规则</button
        ><view class="muted">共 {{ total }} 条</view></view
      ><view v-if="error" class="error">{{ error }}</view
      ><view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
        ><table class="table">
          <thead>
            <tr>
              <th>规则</th>
              <th>前缀</th>
              <th>日期格式</th>
              <th>流水位数</th>
              <th>当前流水</th>
              <th>重置方式</th>
              <th>备注</th>
              <th class="workspace-row-operations">操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in list" :key="row.id">
              <td>
                <strong>{{ row.rule_code }}</strong>
              </td>
              <td>{{ row.prefix }}</td>
              <td>{{ row.date_pattern }}</td>
              <td>{{ row.seq_len }}</td>
              <td>{{ row.current_seq }}</td>
              <td>{{ ['按日', '按月', '按年', '不重置'][row.reset_type - 1] }}</td>
              <td class="muted">{{ row.remark || '-' }}</td>
              <td>
                <view class="actions"
                  ><button v-perm="'system:codeRule:save'" class="small secondary" @click="open(row)">编辑</button
                  ><button v-perm="'system:codeRule:delete'" class="small danger" @click="remove(row)">
                    删除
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
        ><button class="secondary" :disabled="page <= 1" @click="changePage(-1)">上一页</button
        ><text>{{ page }} / {{ totalPages }}</text
        ><button class="secondary" :disabled="page >= totalPages" @click="changePage(1)">下一页</button></view
      ></view
    ><view v-if="modal" class="modal-mask"
      ><view class="modal workspace-dialog small-modal"
        ><view class="modal-title">{{ form.id ? '编辑编码规则' : '新增编码规则' }}</view
        ><view class="workspace-dialog-body"><view class="form-grid"
          ><view class="form-item"><label>规则编码</label><input v-model="form.rule_code" class="input" /></view
          ><view class="form-item"><label>前缀</label><input v-model="form.prefix" class="input" /></view
          ><view class="form-item"
            ><label>日期格式</label><input v-model="form.date_pattern" class="input" placeholder="Ymd" /></view
          ><view class="form-item"
            ><label>流水位数</label><input v-model.number="form.seq_len" class="input" type="number" /></view
          ><view class="form-item"
            ><label>重置方式</label
            ><select v-model.number="form.reset_type" class="select">
              <option :value="1">按日</option>
              <option :value="2">按月</option>
              <option :value="3">按年</option>
              <option :value="4">不重置</option>
            </select></view
          ><view class="form-item"><label>备注</label><input v-model="form.remark" class="input" /></view></view
        ></view><view class="modal-actions"
          ><button class="secondary" @click="modal = false">取消</button
          ><button class="primary" @click="save">保存</button></view
        ></view
      ></view
    ></AppShell
  >
</template>
<style scoped>
.small {
  padding: 5px 9px;
  font-size: 12px;
}
.modal-title {
  font-size: 19px;
  font-weight: 700;
  margin-bottom: 18px;
}
.small-modal {
  width: min(680px, 95vw);
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 22px;
}
.table :is(th, td):nth-child(4), .table :is(th, td):nth-child(5) { text-align: right; font-variant-numeric: tabular-nums; }
.table td:nth-child(2) { font-family: ui-monospace, monospace; }
</style>
