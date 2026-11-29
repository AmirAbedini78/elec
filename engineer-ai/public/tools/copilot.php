<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';

use Myar\Helpers\View;
use Myar\Models\Project;
use Myar\Services\AI\AiOrchestrator;

require_login();
$projects = Project::listForUser(current_user_id());
$providers = AiOrchestrator::providersAvailable();

ob_start();
?>
<div class="container" style="padding:1.5rem 0 3rem">
  <div class="section-head">
    <h2>Engineering AI Copilot</h2>
    <p>دستیار در محدوده داده‌ای که صریحاً اجازه اشتراک می‌دهید. نتایج مهندسی سنگین جعل نمی‌شود.</p>
  </div>

  <?php if (!$providers): ?>
  <div class="alert alert-warn" style="width:auto">کلید AI روی سرور تنظیم نشده است.</div>
  <?php endif; ?>

  <div class="panel">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem">
      <div class="form-row">
        <label>پروژه فعال</label>
        <select id="projectId">
          <option value="">— بدون پروژه —</option>
          <?php foreach ($projects as $p): ?>
            <option value="<?= (int)$p['id'] ?>"><?= e($p['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-row">
        <label>ارائه‌دهنده</label>
        <select id="provider">
          <option value="auto">پیش‌فرض</option>
          <?php foreach ($providers as $pr): ?>
            <option value="<?= e($pr['id']) ?>"><?= e($pr['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-row">
      <label>زمینه اختیاری (مثلاً خلاصه BOM)</label>
      <textarea id="context" placeholder="فقط در صورت رضایت ارسال می‌شود"></textarea>
    </div>
    <label class="check-row"><input type="checkbox" id="consent"> رضایت اشتراک زمینه با AI</label>
    <div class="chat-box" id="chat"></div>
    <div style="display:flex;gap:.5rem;margin-top:.75rem">
      <input id="msg" style="flex:1;padding:.7rem;border-radius:10px;border:1px solid var(--line);background:#0c1422;color:var(--text);font:inherit" placeholder="سوال مهندسی…">
      <button class="btn btn-primary" type="button" id="send">ارسال</button>
    </div>
  </div>
</div>
<script type="module">
import { api } from '/assets/js/app.js';
const chat = document.getElementById('chat');
function bubble(role, text) {
  const d = document.createElement('div');
  d.className = 'bubble ' + role;
  d.textContent = text;
  chat.append(d);
  chat.scrollTop = chat.scrollHeight;
}
document.getElementById('send').addEventListener('click', async () => {
  const message = document.getElementById('msg').value.trim();
  if (!message) return;
  const context = document.getElementById('context').value.trim();
  const consent = document.getElementById('consent').checked;
  if (context && !consent) {
    alert('برای ارسال زمینه، رضایت لازم است.');
    return;
  }
  bubble('user', message);
  document.getElementById('msg').value = '';
  const res = await api('/api/ai.php', {
    action: 'copilot',
    message,
    context: consent ? context : '',
    consent,
    provider: document.getElementById('provider').value,
    project_id: document.getElementById('projectId').value || null,
  });
  bubble('assistant', res.ok ? res.text : (res.error || 'خطا'));
});
</script>
<?php
View::render('AI Copilot', ob_get_clean());
