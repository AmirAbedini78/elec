import { api } from './app.js';

const tabs = Array.from(document.querySelectorAll('.workspace-tabs [role=tab]'));
const frame = document.getElementById('workspace-tool-frame');
const openTool = document.getElementById('workspace-open-tool');
const panelIds = new Set(tabs.map(tab => tab.getAttribute('aria-controls')));

function selectTab(selected) {
  const panelId = selected.getAttribute('aria-controls');
  for (const tab of tabs) {
    tab.setAttribute('aria-selected', String(tab === selected));
    tab.tabIndex = tab === selected ? 0 : -1;
  }
  for (const id of panelIds) {
    document.getElementById(id).hidden = id !== panelId;
  }
  const path = selected.dataset.tool;
  if (path) {
    frame.title = selected.textContent.trim();
    openTool.href = path;
    const panel = document.getElementById(panelId);
    panel.setAttribute('aria-labelledby', selected.id);
    if (frame.getAttribute('src') !== path) frame.src = path;
  }
}

tabs.forEach((tab, index) => {
  tab.addEventListener('click', () => selectTab(tab));
  tab.addEventListener('keydown', event => {
    const next = {
      ArrowLeft: (index + 1) % tabs.length,
      ArrowRight: (index + tabs.length - 1) % tabs.length,
      Home: 0,
      End: tabs.length - 1,
    }[event.key];
    if (next === undefined) return;
    event.preventDefault();
    selectTab(tabs[next]);
    tabs[next].focus();
  });
});

const log = document.getElementById('workspace-chat-log');
const status = document.getElementById('workspace-status');
const chat = document.getElementById('workspace-chat-form');
const calculate = document.getElementById('workspace-calculate');
const startNew = document.getElementById('workspace-new-chat');
const messageBox = document.getElementById('workspace-message');
const controls = [startNew, ...[chat, calculate].map(form => form.querySelector('button[type=submit]'))];
const originalDisabled = controls.map(element => element.disabled);
const conversationParam = new URL(location.href).searchParams.get('conversation');
let conversationId = /^[1-9]\d*$/.test(conversationParam ?? '') && Number.isSafeInteger(Number(conversationParam))
  ? Number(conversationParam)
  : null;
let busy = false;

function rememberConversation(id) {
  conversationId = id;
  const url = new URL(location.href);
  if (id === null) url.searchParams.delete('conversation');
  else url.searchParams.set('conversation', String(id));
  history.replaceState(null, '', url);
}

function append(role, text) {
  const element = document.createElement('div');
  element.className = 'bubble ' + (role === 'user' ? 'user' : 'assistant');
  element.textContent = text;
  log.append(element);
  log.scrollTop = log.scrollHeight;
}

async function request(payload) {
  if (busy) return null;
  busy = true;
  controls.forEach(element => { element.disabled = true; });
  status.textContent = 'در حال پردازش…';
  try {
    const response = await api('/api/workspace.php', { ...payload, conversation_id: conversationId });
    if (!response?.ok) {
      status.textContent = response?.error || 'درخواست انجام نشد.';
      return null;
    }
    status.textContent = '';
    return response;
  } catch {
    status.textContent = 'اتصال به سرور برقرار نشد.';
    return null;
  } finally {
    busy = false;
    controls.forEach((element, index) => { element.disabled = originalDisabled[index]; });
  }
}

async function submit(payload) {
  const response = await request(payload);
  if (!response) return false;
  rememberConversation(response.conversation_id);
  append('user', response.message);
  append('assistant', response.reply);
  return true;
}

chat.addEventListener('submit', async event => {
  event.preventDefault();
  const message = messageBox.value.trim();
  if (!message || busy || originalDisabled[1]) return;
  const succeeded = await submit({
    action: 'chat',
    message,
    autopilot: document.getElementById('workspace-auto').checked,
    share_history: document.getElementById('workspace-share').checked,
  });
  if (succeeded && messageBox.value.trim() === message) messageBox.value = '';
});

calculate.addEventListener('submit', event => {
  event.preventDefault();
  const values = Object.fromEntries(
    [...new FormData(calculate)].filter(([, value]) => value !== '').map(([key, value]) => [key, Number(value)]),
  );
  void submit({ action: 'calculate', call: { tool: 'ohm_law', arguments: values } });
});

startNew.addEventListener('click', () => {
  rememberConversation(null);
  log.replaceChildren();
  status.textContent = '';
  messageBox.focus();
});

if (conversationId !== null) {
  const response = await request({ action: 'history' });
  for (const entry of response?.history ?? []) append(entry.role, entry.content);
}
