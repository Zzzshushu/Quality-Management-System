<script setup>
import { onLaunch } from '@dcloudio/uni-app';
import { useAuthStore } from './store/auth';

onLaunch(() => {
  const auth = useAuthStore();
  if (auth.token) {
    auth.loadProfile().catch(() => auth.clearSession());
  }
});
</script>

<style>
page {
  background: #f4f7fb;
  color: #172033;
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Microsoft YaHei', sans-serif;
  font-size: 14px;
}
* {
  box-sizing: border-box;
}
button {
  border: 0;
}
.page-card {
  background: #fff;
  border-radius: 12px;
  padding: 18px;
  box-shadow: 0 6px 24px rgba(25, 45, 80, 0.06);
}
.toolbar {
  display: flex;
  gap: 10px;
  align-items: center;
  flex-wrap: wrap;
  margin-bottom: 16px;
}
.input,
.select {
  height: 36px;
  border: 1px solid #d8e0eb;
  border-radius: 7px;
  padding: 0 11px;
  background: #fff;
  min-width: 160px;
}
.primary {
  background: #1769e0;
  color: #fff;
  border-radius: 7px;
  padding: 8px 16px;
}
.secondary {
  background: #edf3fc;
  color: #1769e0;
  border-radius: 7px;
  padding: 8px 16px;
}
.danger {
  background: #fff0f0;
  color: #d33b3b;
  border-radius: 7px;
  padding: 6px 12px;
}
.table {
  width: 100%;
  border-collapse: collapse;
}
.table th,
.table td {
  border-bottom: 1px solid #edf0f5;
  padding: 10px 8px;
  text-align: left;
  vertical-align: top;
}
.table th {
  background: #f8fafc;
  color: #65718a;
  font-weight: 600;
}
.muted {
  color: #7a8699;
}
.modal-mask {
  position: fixed;
  inset: 0;
  background: rgba(12, 20, 36, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 50;
  padding: 20px;
}
.modal {
  width: min(720px, 96vw);
  max-height: 88vh;
  overflow: auto;
  background: #fff;
  border-radius: 14px;
  padding: 20px;
}
.form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}
.form-item label {
  display: block;
  margin-bottom: 6px;
  color: #667085;
}
.form-item .input,
.form-item .select {
  width: 100%;
}
.actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
.error {
  color: #c93333;
  margin: 10px 0;
}
.pager {
  display: flex;
  justify-content: flex-end;
  align-items: center;
  gap: 12px;
  margin-top: 14px;
}
.tag {
  display: inline-block;
  border-radius: 999px;
  padding: 3px 9px;
  background: #eef4ff;
  color: #1769e0;
  font-size: 12px;
}
@media (max-width: 760px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
  .table {
    min-width: 720px;
  }
  .table-wrap {
    overflow-x: auto;
  }
}
</style>
