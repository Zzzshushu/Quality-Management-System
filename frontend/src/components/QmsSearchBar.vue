<script setup>
const props = defineProps({
  modelValue: { type: Object, default: () => ({}) },
  fields: { type: Array, default: () => [] }
});
const emit = defineEmits(['update:modelValue', 'search', 'reset']);

function update(key, value) {
  emit('update:modelValue', { ...props.modelValue, [key]: value });
}
</script>

<template>
  <view class="qms-search-bar">
    <view v-for="field in fields" :key="field.key" class="qms-search-field">
      <text class="qms-search-label">{{ field.label }}</text>
      <select
        v-if="field.type === 'select'"
        :value="modelValue[field.key]"
        @change="update(field.key, $event.target.value)"
      >
        <option value="">{{ field.placeholder || '全部' }}</option>
        <option v-for="option in field.options || []" :key="option.value" :value="option.value">
          {{ option.label }}
        </option>
      </select>
      <input
        v-else
        :value="modelValue[field.key]"
        :type="field.inputType || 'text'"
        :placeholder="field.placeholder || ''"
        @input="update(field.key, $event.target.value)"
        @confirm="emit('search')"
      />
    </view>
    <button class="primary" @click="emit('search')">查询</button>
    <button class="secondary" @click="emit('reset')">重置</button>
  </view>
</template>

<style scoped>
.qms-search-bar {
  display: flex;
  gap: 10px;
  align-items: flex-end;
  flex-wrap: wrap;
  margin-bottom: 14px;
}
.qms-search-field {
  display: flex;
  flex-direction: column;
  gap: 5px;
}
.qms-search-label {
  font-size: 12px;
  color: #667085;
}
.qms-search-bar input,
.qms-search-bar select {
  height: 36px;
  border: 1px solid #d8e0eb;
  border-radius: 7px;
  padding: 0 10px;
  min-width: 160px;
  background: #fff;
}
</style>
