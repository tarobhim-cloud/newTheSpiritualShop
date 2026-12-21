// Side menu and top bar of the customer, pandit and admin panels.
import { useEffect, useRef, useState } from 'react';
import { A, Btn, Flash, Form, Icon, label, useApp } from './core.jsx';

const ROOT = { admin: 'admin', pandit: 'pandit', customer: 'account' };
const STATUS = { pending: 'We have your application and will check it soon.', under_review: 'Our team is checking your details.', rejected: 'Please update your details or call us.', suspended: 'Please call us about your profile.' };

/** The longest menu link that matches the page is the current one. */
function current(menu, root, path, view) {
  const here = path.replace(/^\/|\/$/g, '');
  let best = '';
  menu.forEach(([, items]) => items.forEach(([, link]) => {
    const [p, q] = link.split('?');
    const hit = q ? here === p && q === 'view=' + view : here === p || (p !== root && (here + '/').startsWith(p + '/'));
    if (hit && link.length > best.length) { best = link; }
  }));
  return best;
}

export default function PanelLayout({ children }) {
  const { data: { area, shared }, visitKey } = useApp(), { site, user, menu, pandit } = shared;
  const [open, setOpen] = useState(false), side = useRef(null), root = ROOT[area];
  const best = current(menu, root, shared.path, shared.query.view || '');
  useEffect(() => { setOpen(false); const on = side.current.querySelector('.on'); if (on && (on.offsetTop < side.current.scrollTop || on.offsetTop > side.current.scrollTop + side.current.clientHeight - 60)) { side.current.scrollTop = Math.max(0, on.offsetTop - 300); } }, [visitKey]);
  useEffect(() => {
    if (!open) { return undefined; }
    const out = e => { if (!side.current.contains(e.target) || e.key === 'Escape') { setOpen(false); } };
    document.addEventListener('click', out);
    return () => document.removeEventListener('click', out);
  }, [open]);
  return <>
    <a className="skip" href="#main">Skip to content</a>
    <div className="shell">
      <nav className={'side' + (open ? ' open' : '')} aria-label="Dashboard" ref={side}>
        <A className="logo" href={root}><img src={site.logo} alt={site.site_name} width="480" height="380" /></A>
        {menu.map(([group, items]) => <div key={group}>{group && <div className="grp">{group}</div>}{items.map(([t, link, icon, n]) => <A key={link} className={'item' + (link === best ? ' on' : '')} href={link} aria-current={link === best ? 'page' : undefined}><Icon n={icon} />{t}{n > 0 && <b>{n}</b>}</A>)}</div>)}
      </nav>
      <div>
        <header className="top"><button type="button" className="btn btn-line btn-sm side-toggle" aria-label="Open menu" aria-expanded={open} onClick={e => { e.stopPropagation(); setOpen(!open); }}><Icon n="list" /></button><strong>{user?.name}</strong><span className="sp" /><A href=""><Icon n="shop" /> <span className="d-none d-sm-inline">View website</span></A><Form action="logout"><Btn className="btn-line btn-sm">Log out</Btn></Form></header>
        <main className="main" id="main" tabIndex={-1}>
          <Flash />
          {pandit && pandit.status !== 'approved' && <div className="alert alert-info"><strong>Profile status: {label(pandit.status)}.</strong> {STATUS[pandit.status]} {pandit.note}</div>}
          {children}
        </main>
      </div>
    </div>
  </>;
}
