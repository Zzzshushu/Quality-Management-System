<script setup>
import { reactive, ref } from 'vue';
import AppShell from '../../components/AppShell.vue';
import { useAuthStore } from '../../store/auth';

const auth = useAuthStore();
const form = reactive({ old_password: '', new_password: '', confirm_password: '' });
const loading = ref(false);
const message = ref('');

async function submit() {
  if (form.new_password !== form.confirm_password) {
    message.value = '两次输入的新密码不一致';
    return;
  }
  loading.value = true;
  message.value = '';
  try {
    await auth.changeCurrentPassword(form.old_password, form.new_password);
    uni.showToast({ title: '密码已修改，请重新登录', icon: 'none' });
    setTimeout(() => uni.reLaunch({ url: '/pages/login/index' }), 700);
  } catch (err) {
    message.value = err.message;
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <AppShell>
    <view class="page-card profile-card">
      <view class="section-title">修改登录密码</view>
      <view class="muted">密码至少 10 位，并同时包含字母和数字。修改后所有旧 Token 将立即失效。</view>
      <view class="form-item"
        ><label>原密码</label><input v-model="form.old_password" class="input" type="password"
      /></view>
      <view class="form-item"
        ><label>新密码</label><input v-model="form.new_password" class="input" type="password"
      /></view>
      <view class="form-item"
        ><label>确认新密码</label><input v-model="form.confirm_password" class="input" type="password"
      /></view>
      <view v-if="message" class="error">{{ message }}</view>
      <button class="primary save-button" :loading="loading" @click="submit">更新密码</button>
    </view>
  </AppShell>
</template>

<style scoped>
.profile-card {
  max-width: 560px;
}
.section-title {
  font-size: 19px;
  font-weight: 700;
  margin-bottom: 8px;
}
.form-item {
  margin-top: 18px;
}
.form-item label {
  display: block;
  margin-bottom: 6px;
  color: var(--qms-text-secondary);
}
.form-item .input {
  width: 100%;
}
.save-button {
  margin-top: 22px;
}
.profile-card .muted { padding: 10px 12px; border-radius: 8px; background: var(--qms-primary-soft); line-height: 1.6; }
@media (max-width: 540px) { .profile-card .save-button { width: 100%; } }
</style>
