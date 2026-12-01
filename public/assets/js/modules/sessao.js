// RF002: consultas de estado nunca renovam a sessão. Só o botão faz POST/CSRF.
export function iniciarAvisoSessao() {
  const dialog = document.querySelector('[data-session-warning]');
  if (!dialog) return;
  const message = dialog.querySelector('[data-session-message]');
  const button = dialog.querySelector('[data-session-renew]');
  const originalMessage = message.textContent;
  let deadline = Date.now() + Number(dialog.dataset.remaining) * 1000;
  let warned = false;
  let checking = null;
  let leaving = false;
  const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel('cogran-sessao') : null;
  const leave = () => {
    if (leaving) return;
    leaving = true;
    document.documentElement.classList.add('session-stale');
    location.replace(dialog.dataset.loginUrl);
  };
  const apply = data => {
    if (data.sucesso !== true || !Number.isFinite(data.segundosRestantes) || data.segundosRestantes <= 0) throw new Error('estado');
    deadline = Date.now() + data.segundosRestantes * 1000;
    if (data.segundosRestantes > 60) {
      warned = false;
      if (dialog.open) dialog.close();
    } else if (!warned) { warned = true; dialog.showModal(); }
  };
  const request = async (url, options) => {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    try {
      const response = await fetch(url, { ...options, signal: controller.signal });
      const data = response.ok ? await response.json() : null;
      return { ok: response.ok, status: response.status, data };
    } finally { clearTimeout(timeout); }
  };
  const refresh = () => {
    if (leaving) return Promise.resolve();
    if (checking) return checking;
    checking = (async () => {
      try {
        const response = await request(dialog.dataset.statusUrl, { credentials: 'same-origin', cache: 'no-store' });
        if (response.status === 401) { leave(); return; }
        if (!response.ok) throw new Error('estado');
        apply(response.data);
      } catch {
        message.textContent = 'Não foi possível verificar a sessão. Salve seu trabalho e entre novamente se necessário.';
        if (Date.now() >= deadline) leave();
      } finally { checking = null; }
    })();
    return checking;
  };
  const check = async () => {
    if (leaving) return;
    const remaining = deadline - Date.now();
    if (remaining <= 0 || (remaining <= 60000 && !warned)) await refresh();
  };
  const interval = setInterval(check, 1000);
  check();
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
  // Apenas um aviso, sem tokens/IDs: o servidor decide a validade.
  if (channel) channel.addEventListener('message', event => {
    if (event.data?.tipo === 'conferir') refresh();
  });
  button.addEventListener('click', async () => {
    if (button.disabled || leaving) return;
    button.disabled = true;
    try {
      const token = document.querySelector('input[name="_csrf"]').value;
      const response = await request(dialog.dataset.renewUrl, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
        body: new URLSearchParams({ _csrf: token }),
      });
      if (response.status === 401) { leave(); return; }
      if (!response.ok) throw new Error('renew');
      apply(response.data);
      message.textContent = originalMessage;
      channel?.postMessage({ tipo: 'conferir' });
    } catch {
      message.textContent = 'Não foi possível renovar. Salve seu trabalho e entre novamente se a sessão expirar.';
    } finally { button.disabled = false; }
  });
  addEventListener('pagehide', () => {
    clearInterval(interval);
    channel?.close();
    document.documentElement.classList.add('session-stale');
  });
  addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
}
