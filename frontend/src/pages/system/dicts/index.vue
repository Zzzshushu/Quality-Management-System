<script setup>
import { onMounted, reactive, ref } from 'vue';
import AppShell from '../../../components/AppShell.vue';
import { dictApi } from '../../../api/system';
import { useDictionaryStore } from '../../../store/dictionaries';

const types = ref([]);
const total = ref(0);
const page = ref(1);
const pageSize = ref(20);
const keyword = ref('');
const currentType = ref(null);
const items = ref([]);
const error = ref('');
const typeModal = ref(false);
const itemModal = ref(false);
const typeForm = reactive({ id: 0, dict_code: '', dict_name: '', status: 1 });
const itemForm = reactive({ id: 0, dict_code: '', item_value: '', item_label: '', sort: 0, status: 1 });
const dictionaries = useDictionaryStore();

async function loadTypes() {
  try {
    const result = await dictApi.types({ page: page.value, page_size: pageSize.value, keyword: keyword.value });
    types.value = result.list || [];
    total.value = result.total || 0;
    if (!currentType.value && types.value.length) await selectType(types.value[0]);
  } catch (err) {
    error.value = err.message;
  }
}

async function selectType(type) {
  currentType.value = type;
  try {
    items.value = await dictApi.items(type.dict_code);
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}

function openType(type = null) {
  Object.assign(
    typeForm,
    type
      ? { id: type.id, dict_code: type.dict_code, dict_name: type.dict_name, status: type.status }
      : { id: 0, dict_code: '', dict_name: '', status: 1 }
  );
  typeModal.value = true;
}
async function saveType() {
  try {
    await dictApi.saveType({ ...typeForm });
    typeModal.value = false;
    dictionaries.invalidate();
    await loadTypes();
    uni.showToast({ title: '保存成功', icon: 'success' });
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}
function removeType(type) {
  uni.showModal({
    title: '删除字典',
    content: `确认删除“${type.dict_name}”吗？`,
    success: async ({ confirm }) => {
      if (!confirm) return;
      try {
        await dictApi.removeType(type.id);
        dictionaries.invalidate(type.dict_code);
        if (currentType.value?.id === type.id) currentType.value = null;
        await loadTypes();
      } catch (err) {
        uni.showToast({ title: err.message, icon: 'none' });
      }
    }
  });
}
function openItem(item = null) {
  if (!currentType.value) return;
  Object.assign(
    itemForm,
    item
      ? {
          id: item.id,
          dict_code: item.dict_code,
          item_value: item.item_value,
          item_label: item.item_label,
          sort: item.sort,
          status: item.status
        }
      : { id: 0, dict_code: currentType.value.dict_code, item_value: '', item_label: '', sort: 0, status: 1 }
  );
  itemModal.value = true;
}
async function saveItem() {
  try {
    await dictApi.saveItem({ ...itemForm });
    itemModal.value = false;
    dictionaries.invalidate(itemForm.dict_code);
    await selectType(currentType.value);
    await loadTypes();
    uni.showToast({ title: '保存成功', icon: 'success' });
  } catch (err) {
    uni.showToast({ title: err.message, icon: 'none' });
  }
}
function removeItem(item) {
  uni.showModal({
    title: '删除字典项',
    content: `确认删除“${item.item_label}”吗？`,
    success: async ({ confirm }) => {
      if (!confirm) return;
      try {
        await dictApi.removeItem(item.id);
        dictionaries.invalidate(itemForm.dict_code || currentType.value?.dict_code);
        await selectType(currentType.value);
        await loadTypes();
      } catch (err) {
        uni.showToast({ title: err.message, icon: 'none' });
      }
    }
  });
}
onMounted(loadTypes);
</script>
<template>
  <AppShell
    ><view class="dict-layout"
      ><view class="page-card type-panel"
        ><view class="toolbar"
          ><input
            v-model="keyword"
            class="input compact"
            placeholder="字典编码 / 名称"
            @confirm="
              page = 1;
              loadTypes();
            "
          /><button
            class="secondary"
            @click="
              page = 1;
              loadTypes();
            "
          >
            查询</button
          ><button v-perm="'system:dictType:save'" class="primary" @click="openType()">新增</button></view
        ><view v-if="error" class="error">{{ error }}</view
        ><view
          v-for="type in types"
          :key="type.id"
          :class="['type-row', currentType?.id === type.id && 'active']"
          @click="selectType(type)"
          ><view
            ><view class="type-name">{{ type.dict_name }}</view
            ><view class="muted">{{ type.dict_code }} · {{ type.item_count }} 项</view></view
          ><view class="actions"
            ><button v-perm="'system:dictType:save'" class="tiny secondary" @click.stop="openType(type)">编辑</button
            ><button v-perm="'system:dictType:delete'" class="tiny danger" @click.stop="removeType(type)">
              删除
            </button></view
          ></view
        ></view
      ><view class="page-card item-panel"
        ><view class="toolbar"
          ><view class="section-title">{{ currentType?.dict_name || '字典项' }}</view
          ><button v-if="currentType" v-perm="'system:dictItem:save'" class="primary" @click="openItem()">
            新增字典项
          </button></view
        ><view class="table-wrap workspace-list" tabindex="0" role="region" aria-label="列表，可横向滚动"
          ><table class="table">
            <thead>
              <tr>
                <th>值</th>
                <th>显示文本</th>
                <th>排序</th>
                <th>状态</th>
                <th class="workspace-row-operations">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in items" :key="item.id">
                <td>{{ item.item_value }}</td>
                <td>{{ item.item_label }}</td>
                <td>{{ item.sort }}</td>
                <td>
                  <span :class="['tag', item.status === 1 ? 'ok' : 'off']">{{
                    item.status === 1 ? '启用' : '停用'
                  }}</span>
                </td>
                <td>
                  <view class="actions"
                    ><button v-perm="'system:dictItem:save'" class="tiny secondary" @click="openItem(item)">编辑</button
                    ><button v-perm="'system:dictItem:delete'" class="tiny danger" @click="removeItem(item)">
                      删除
                    </button></view
                  >
                </td>
              </tr>
              <tr v-if="!items.length">
                <td colspan="5" class="muted">请选择字典类型或新增字典项</td>
              </tr>
            </tbody>
          </table></view
        ></view
      ></view
    ><view v-if="typeModal" class="modal-mask"
      ><view class="modal workspace-dialog small-modal"
        ><view class="modal-title">{{ typeForm.id ? '编辑字典' : '新增字典' }}</view
        ><view class="workspace-dialog-body"><view class="form-item"><label>字典编码</label><input v-model="typeForm.dict_code" class="input" /></view
        ><view class="form-item"><label>字典名称</label><input v-model="typeForm.dict_name" class="input" /></view
        ><view class="form-item"
          ><label>状态</label
          ><select v-model.number="typeForm.status" class="select">
            <option :value="1">启用</option>
            <option :value="0">停用</option>
          </select></view
        ></view><view class="modal-actions"
          ><button class="secondary" @click="typeModal = false">取消</button
          ><button class="primary" @click="saveType">保存</button></view
        ></view
      ></view
    ><view v-if="itemModal" class="modal-mask"
      ><view class="modal workspace-dialog small-modal"
        ><view class="modal-title">{{ itemForm.id ? '编辑字典项' : '新增字典项' }}</view
        ><view class="workspace-dialog-body"><view class="form-item"><label>字典值</label><input v-model="itemForm.item_value" class="input" /></view
        ><view class="form-item"><label>显示文本</label><input v-model="itemForm.item_label" class="input" /></view
        ><view class="form-item"
          ><label>排序</label><input v-model.number="itemForm.sort" class="input" type="number" /></view
        ><view class="form-item"
          ><label>状态</label
          ><select v-model.number="itemForm.status" class="select">
            <option :value="1">启用</option>
            <option :value="0">停用</option>
          </select></view
        ></view><view class="modal-actions"
          ><button class="secondary" @click="itemModal = false">取消</button
          ><button class="primary" @click="saveItem">保存</button></view
        ></view
      ></view
    ></AppShell
  >
</template>
<style scoped>
.dict-layout {
  display: grid;
  grid-template-columns: 360px minmax(0, 1fr);
  gap: 16px;
}
.compact {
  min-width: 0;
  width: 120px;
}
.type-panel {
  padding: 14px;
}
.item-panel {
  min-width: 0;
}
.type-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px;
  border-bottom: 1px solid #edf0f5;
  cursor: pointer;
}
.type-row.active {
  background: #eef5ff;
  border-radius: 8px;
}
.type-name {
  font-weight: 650;
  margin-bottom: 3px;
}
.tiny {
  padding: 3px 7px;
  font-size: 11px;
}
.section-title {
  font-size: 18px;
  font-weight: 700;
  margin-right: auto;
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
.small-modal {
  width: min(430px, 95vw);
}
.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 22px;
}
@media (max-width: 900px) {
  .dict-layout {
    grid-template-columns: 1fr;
  }
}
.dict-layout > view { min-width: 0; }
.item-panel .table td:nth-child(2) { min-width: 120px; white-space: normal; overflow-wrap: anywhere; }
.type-panel .toolbar { align-items: flex-start; }
</style>
