// Shared page overlay for recordings: blurs secrets, draws a cursor, click markers and captions.
// The site footer (public author contact) is left as is.
export const INIT = () => {
  const re = /[\w.+-]+@[\w-]+\.[\w.-]+|\b(?:sk|mm|pk|key)[-_][A-Za-z0-9_-]{6,}|\b[A-Za-z0-9_-]{32,}\b/;
  const blur = 'blur(6px)';
  const columns = /^(prefix|key|api key|token|secret|email|e-mail|ip|ip address)$/i;
  // Only write when needed, so observing style changes does not loop.
  const set = el => { if (el.style.filter !== blur) el.style.filter = blur; };
  const apply = () => {
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      const el = walker.currentNode.parentElement;
      if (el && !el.closest('#pf-caption, footer') && re.test(walker.currentNode.nodeValue)) set(el);
    }
    document.querySelectorAll('input, textarea').forEach(el => {
      if (el.type === 'email' || el.type === 'password' || /key|token|secret|email|password/i.test(el.name + el.id) || re.test(el.value)) set(el);
    });
    document.querySelectorAll('table').forEach(table => {
      [...table.querySelectorAll('thead th')].forEach((th, i) => {
        if (columns.test(th.innerText.trim())) table.querySelectorAll('tbody tr').forEach(tr => { if (tr.children[i]) set(tr.children[i]); });
      });
    });
  };
  const start = () => {
    const css = document.createElement('style');
    css.textContent = `
      #pf-cursor{position:fixed;z-index:2147483647;width:22px;height:22px;margin:-3px 0 0 -3px;pointer-events:none;
        background:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><path d='M3 2l7 19 2.5-7.5L20 11z' fill='black' stroke='white' stroke-width='1.5'/></svg>") no-repeat;}
      .pf-click{position:fixed;z-index:2147483646;width:44px;height:44px;margin:-22px 0 0 -22px;border-radius:50%;
        border:3px solid rgba(245,158,11,.95);background:rgba(245,158,11,.25);pointer-events:none;animation:pf 700ms ease-out forwards}
      @keyframes pf{from{transform:scale(.3);opacity:1}to{transform:scale(1.5);opacity:0}}
      #pf-caption{position:fixed;z-index:2147483645;left:50%;bottom:28px;transform:translateX(-50%);max-width:80%;
        padding:12px 22px;border-radius:12px;background:rgba(17,24,39,.88);color:#fff;font:600 20px/1.35 system-ui,sans-serif;
        box-shadow:0 8px 24px rgba(0,0,0,.25);pointer-events:none}`;
    document.head.appendChild(css);
    const cursor = document.createElement('div');
    cursor.id = 'pf-cursor';
    const pos = JSON.parse(sessionStorage.getItem('pf-pos') || '[720,450]');
    cursor.style.left = pos[0] + 'px'; cursor.style.top = pos[1] + 'px';
    document.body.appendChild(cursor);
    document.addEventListener('mousemove', e => {
      cursor.style.left = e.clientX + 'px'; cursor.style.top = e.clientY + 'px';
      sessionStorage.setItem('pf-pos', JSON.stringify([e.clientX, e.clientY]));
    }, true);
    document.addEventListener('mousedown', e => {
      const ring = document.createElement('div'); ring.className = 'pf-click';
      ring.style.left = e.clientX + 'px'; ring.style.top = e.clientY + 'px';
      document.body.appendChild(ring); setTimeout(() => ring.remove(), 800);
    }, true);
    const text = sessionStorage.getItem('pf-caption');
    if (text) window.__pfCaption(text);
    apply();
    new MutationObserver(apply).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['style', 'class', 'value'] });
  };
  window.__pfCaption = text => {
    sessionStorage.setItem('pf-caption', text);
    let box = document.getElementById('pf-caption');
    if (!box) { box = document.createElement('div'); box.id = 'pf-caption'; document.body.appendChild(box); }
    box.textContent = text;
  };
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
};
