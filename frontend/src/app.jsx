// The application: loads page data from PHP, keeps the address bar and history right, and picks the layout.
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { Ctx, setBase, url } from './core.jsx';
import SiteLayout from './layout-site.jsx';
import PanelLayout from './layout-panel.jsx';

/* Each group of pages is a separate file, so a shopper never downloads the admin panel. */
const pages = {};
const groups = { shop: () => import('./pages/shop.jsx'), account: () => import('./pages/account.jsx'), admin: () => import('./pages/admin.jsx') };
export async function loadPages(name) {
  if (pages[name]) { return; }
  const dir = name.split('/')[0];
  Object.assign(pages, (await groups[dir === 'admin' ? 'admin' : dir === 'site' || dir === 'auth' ? 'shop' : 'account']()).default);
}

export function App({ first }) {
  const [state, setState] = useState({ data: first, key: 0 });
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState(null);
  const now = useRef(state); // what is on screen, for use inside visit()
  const seq = useRef(0);
  const after = useRef(null); // what to do with scroll and focus once the new page is drawn
  setBase(state.data.shared.base);

  const toast = useCallback((msg, bad, cart) => setNote({ msg, bad, cart, id: Date.now() }), []);
  const setCart = useCallback(n => setState(s => (now.current = { ...s, data: { ...s.data, shared: { ...s.data.shared, cart: n } } })), []);

  const visit = useCallback(async (href, { body, keep = false, pop = null } = {}) => {
    const id = ++seq.current, hash = body ? '' : new URL(href, location.href).hash;
    if (!body && now.current.old) { location.assign(href); return; } // the site was updated since this tab was opened
    if (pop === null) { history.replaceState({ y: scrollY }, ''); }
    setBusy(true);
    try {
      const r = await fetch(href, { method: body ? 'POST' : 'GET', body, headers: { 'X-Spa': '1' }, credentials: 'same-origin' });
      if (!r.headers.get('X-Spa')) { location.assign(body ? (r.redirected ? r.url : location.href) : href); return; } // a file or another site's page
      const data = await r.json();
      try { await loadPages(data.page); } catch { location.assign(body ? r.url : href); return; } // the site was updated and this file has a new name
      if (id !== seq.current) { return; }
      const to = r.url.split('#')[0] + hash, same = to.split(/[?#]/)[0] === location.href.split(/[?#]/)[0], failed = data.shared.flash.some(f => f[0] === 'error');
      if (pop === null) { history[to === location.href ? 'replaceState' : 'pushState']({ y: 0 }, '', to); }
      // After an error the page stays as it is, so nothing typed is lost.
      const stay = data.page === now.current.data.page && ((body && same && failed) || (keep && same));
      after.current = { y: pop ?? 0, hash, still: pop === null && same && (keep || (body && !data.shared.flash.length)), focus: !stay };
      now.current = { data, key: now.current.key + (stay ? 0 : 1), old: data.shared.v !== first.shared.v };
      setState(now.current);
    } catch (e) {
      if (id === seq.current) { toast(body ? 'We could not reach the website. Please check your internet connection and try again.' : 'This page could not be opened. Please check your internet connection.', true); if (pop !== null) { location.reload(); } }
    } finally { if (id === seq.current) { setBusy(false); } }
  }, [first, toast]);

  useEffect(() => {
    history.scrollRestoration = 'manual';
    const click = e => { // every ordinary link inside the website, also those in page text
      const a = e.target.closest?.('a[href]');
      if (!a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || a.target || a.hasAttribute('download') || 'native' in a.dataset) { return; }
      const root = url(''), u = new URL(a.href, location.href);
      if (u.origin !== location.origin || !(u.pathname + '/').startsWith(root) || u.pathname.startsWith(url('assets/')) || u.pathname.startsWith(url('uploads/'))) { return; }
      if (u.hash && u.pathname === location.pathname && u.search === location.search) { return; }
      e.preventDefault();
      visit(u.href);
    };
    const back = e => { if (e.state) { visit(location.href, { pop: e.state.y || 0 }); } };
    if (!history.state) { history.replaceState({ y: 0 }, ''); }
    document.addEventListener('click', click);
    addEventListener('popstate', back);
    if (location.hash) { document.getElementById(decodeURIComponent(location.hash.slice(1)))?.scrollIntoView(); }
    return () => { document.removeEventListener('click', click); removeEventListener('popstate', back); };
  }, [visit]);

  const { data, key } = state, panel = !['site', 'bare'].includes(data.area);
  useLayoutEffect(() => {
    document.title = data.title;
    document.body.classList.toggle('panel', panel);
    const css = document.getElementById('panel-css');
    if (css) { css.media = panel ? 'all' : 'not all'; }
  }, [data.title, panel]);
  useLayoutEffect(() => {
    const a = after.current;
    if (!a) { return; }
    after.current = null;
    if (a.focus) { document.getElementById('main')?.focus({ preventScroll: true }); }
    const t = a.hash && document.getElementById(decodeURIComponent(a.hash.slice(1)));
    if (t) { t.scrollIntoView(); } else if (!a.still) { scrollTo({ top: a.y, behavior: 'instant' }); }
  }, [state]);
  useEffect(() => { if (!note) { return undefined; } const t = setTimeout(() => setNote(null), 4500); return () => clearTimeout(t); }, [note]);

  const ctx = useMemo(() => ({ data, visit, toast, setCart, visitKey: key }), [data, key, visit, toast, setCart]);
  const Page = pages[data.page], Layout = data.area === 'bare' ? ({ children }) => children : panel ? PanelLayout : SiteLayout;
  return <Ctx.Provider value={ctx}>
    {busy && <div className="loadbar" role="progressbar" aria-label="Loading" />}
    <Layout><Page key={key} {...data.props} /></Layout>
    {note && <div key={note.id} className={'toast-msg' + (note.bad ? ' bad' : '')} role="status">{note.msg}{note.cart && <a href={url('cart')}>View cart</a>}</div>}
  </Ctx.Provider>;
}
