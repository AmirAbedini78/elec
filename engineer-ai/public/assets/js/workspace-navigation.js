const workspace = document.querySelector('.engineering-workspace');
let request;
let mount = 0;

async function openSection(url, push) {
  request?.abort();
  const controller = new AbortController();
  request = controller;
  workspace.setAttribute('aria-busy', 'true');
  try {
    const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin' });
    if (!response.ok || new URL(response.url).pathname !== '/') throw new Error('Unable to open section');
    const source = new DOMParser().parseFromString(await response.text(), 'text/html');
    const content = source.querySelector('#workspace-content');
    const nav = source.querySelector('.workspace-tabs');
    if (!content || !nav) throw new Error('Missing section');
    if (controller.signal.aborted) return;
    const scripts = [...content.querySelectorAll('script[type="module"]')];
    scripts.forEach(script => script.remove());
    document.querySelector('#workspace-content').replaceWith(content);
    workspace.querySelector('.workspace-tabs').replaceWith(nav);
    if (push && location.href !== url.href) history.pushState(null, '', url);
    for (const original of scripts) {
      const script = document.createElement('script');
      script.type = 'module';
      if (original.hasAttribute('src')) {
        const src = new URL(original.getAttribute('src'), url);
        if (src.origin !== location.origin) continue;
        if (original.hasAttribute('data-workspace-repeat')) src.searchParams.set('mount', String(++mount));
        script.src = src.href;
      } else {
        script.textContent = original.textContent;
      }
      content.append(script);
    }
    const heading = content.querySelector('h1, h2');
    heading?.setAttribute('tabindex', '-1');
    heading?.focus({ preventScroll: true });
    window.scrollTo(0, 0);
  } catch {
    if (!controller.signal.aborted) location.assign(url);
  } finally {
    if (request === controller) workspace.removeAttribute('aria-busy');
  }
}

workspace?.addEventListener('click', event => {
  const link = event.target.closest('a[data-workspace-link]');
  if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target) return;
  const url = new URL(link.href);
  if (url.origin !== location.origin || url.pathname !== '/') return;
  event.preventDefault();
  void openSection(url, true);
});

window.addEventListener('popstate', () => {
  if (workspace && location.pathname === '/') void openSection(new URL(location.href), false);
});
