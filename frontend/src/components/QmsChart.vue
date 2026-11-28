<script setup>
defineProps({
  title: { type: String, default: '' },
  points: { type: Array, default: () => [] }
});

function maxValue(points) {
  return Math.max(1, ...points.map((item) => Number(item.value) || 0));
}
</script>

<template>
  <view class="qms-chart">
    <view v-if="title" class="qms-chart-title">{{ title }}</view>
    <view class="qms-chart-bars">
      <view
        v-for="(point, index) in points"
        :key="index"
        class="qms-chart-bar"
        :style="{ height: `${Math.max(4, ((Number(point.value) || 0) / maxValue(points)) * 100)}%` }"
        :title="`${point.label}: ${point.value}`"
      />
    </view>
    <view class="qms-chart-labels"
      ><text v-for="(point, index) in points" :key="index">{{ point.label }}</text></view
    >
  </view>
</template>

<style scoped>
.qms-chart {
  border: 1px solid #e9edf4;
  border-radius: 10px;
  padding: 14px;
  background: #fff;
}
.qms-chart-title {
  font-weight: 700;
  margin-bottom: 12px;
}
.qms-chart-bars {
  height: 140px;
  display: flex;
  align-items: flex-end;
  gap: 8px;
}
.qms-chart-bar {
  flex: 1;
  background: #2778f2;
  border-radius: 5px 5px 0 0;
}
.qms-chart-labels {
  display: flex;
  gap: 8px;
  margin-top: 6px;
}
.qms-chart-labels text {
  flex: 1;
  text-align: center;
  font-size: 11px;
  color: #7a8699;
}
</style>
