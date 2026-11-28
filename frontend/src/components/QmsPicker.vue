<script setup>
defineProps({
  modelValue: { type: [String, Number], default: '' },
  options: { type: Array, default: () => [] },
  label: { type: String, default: '' },
  placeholder: { type: String, default: '请选择' }
});
const emit = defineEmits(['update:modelValue']);

function onChange(event) {
  emit('update:modelValue', event.detail?.value);
}
</script>

<template>
  <picker
    :value="options.findIndex((item) => item.value === modelValue)"
    :range="options"
    range-key="label"
    @change="onChange"
  >
    <view class="qms-picker">
      <text v-if="label" class="qms-picker-label">{{ label }}</text>
      <text>{{ options.find((item) => item.value === modelValue)?.label || placeholder }}</text>
    </view>
  </picker>
</template>

<style scoped>
.qms-picker {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 36px;
  border: 1px solid #d8e0eb;
  border-radius: 7px;
  padding: 0 11px;
  background: #fff;
}
.qms-picker-label {
  color: #667085;
}
</style>
