<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
  modelValue: { type: [Number, String], default: '' },
  label: { type: String, required: true },
  placeholder: { type: String, required: true },
  emptyLabel: { type: String, required: true },
  selectedLabel: { type: String, default: '' },
  search: { type: Function, required: true }
});
const emit = defineEmits(['update:modelValue']);

const keyword = ref('');
const results = ref([]);
const selected = ref(null);
const busy = ref(false);
const message = ref('');
const selection = computed(() => {
  if (!props.modelValue) return null;
  if (String(selected.value?.id) === String(props.modelValue)) return selected.value;
  return { id: props.modelValue, label: props.selectedLabel || '当前关联记录' };
});
const options = computed(() => {
  const item = selection.value;
  if (!item || results.value.some((row) => String(row.id) === String(item.id))) return results.value;
  return [item, ...results.value];
});

async function runSearch() {
  if (busy.value) return;
  busy.value = true;
  message.value = '';
  try {
    results.value = await props.search(keyword.value.trim());
    if (!results.value.length) message.value = '没有匹配的记录';
  } catch (error) {
    results.value = [];
    message.value = error.message || '查询失败，请重试';
  } finally {
    busy.value = false;
  }
}

function select(event) {
  const value = event.target.value;
  selected.value = options.value.find((row) => String(row.id) === value) || null;
  emit('update:modelValue', value);
}
</script>

<template>
  <view class="record-select">
    <text>{{ label }}</text>
    <view class="record-search">
      <input v-model="keyword" :placeholder="placeholder" @confirm="runSearch" />
      <button type="button" :disabled="busy" @click="runSearch">{{ busy ? '查询中' : '查找' }}</button>
    </view>
    <select :aria-label="label" :value="String(modelValue || '')" @change="select">
      <option value="">{{ emptyLabel }}</option>
      <option v-for="item in options" :key="item.id" :value="String(item.id)">{{ item.label }}</option>
    </select>
    <text v-if="message" class="record-message" role="status">{{ message }}</text>
  </view>
</template>

<style scoped>
.record-select {
  display: grid;
  align-content: start;
  gap: 6px;
  min-width: 0;
  color: #4c5b72;
  font-size: 13px;
}
.record-search {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 6px;
}
input,
select {
  box-sizing: border-box;
  width: 100%;
  min-height: 36px;
  padding: 7px 9px;
  border: 1px solid #d7dfea;
  border-radius: 6px;
  background: #fff;
  color: #24344f;
}
button {
  margin: 0;
  padding: 0 12px;
  color: #3d55b4;
  background: #eef1f6;
  font-size: 13px;
}
.record-message {
  color: #64748b;
  font-size: 12px;
}
</style>
