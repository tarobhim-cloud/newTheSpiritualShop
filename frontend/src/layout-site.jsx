// Header, menus, footer and the panchang dock of the public website.
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import { A, Flash, Icon, Nl, useApp, useShared, waLink } from './core.jsx';
import * as P from './panchang.js';

const PANDIT = [['Find a Pandit', 'find-pandit'], ['Browse pooja services', 'pooja-services'], ['Popular poojas', 'pandit-ji#popular'], ['Book a Pandit', 'book-pandit'], ['Become a Pandit', 'pandit/register'], ['Pandit login', 'pandit/login']];
const GIFTS = [['Festival collection', 'festival'], ['Birthday and party', 'party'], ['Spiritual gifts', 'gifts']];

/** Runs `close` on Escape, on a click outside `ref`, and when a new page opens. */
function useDismiss(open, close, ref) {
  const { visitKey } = useApp();
  useEffect(() => { close(); }, [visitKey]); // eslint-disable-line
  useEffect(() => {
    if (!open) { return undefined; }
    const out = e => { if (!ref.current?.contains(e.target)) { close(); } }, key = e => { if (e.key === 'Escape') { close(); } };
    document.addEventListener('click', out);
    document.addEventListener('keydown', key);
    return () => { document.removeEventListener('click', out); document.removeEventListener('keydown', key); };
  }, [open]); // eslint-disable-line
}

function Drop({ text, href, on, children }) {
  const [open, setOpen] = useState(false), ref = useRef(null);
  useDismiss(open, () => setOpen(false), ref);
  return <li className="dropdown" ref={ref}>
    <A className={'nav-link dropdown-toggle' + (on ? ' on' : '')} href={href} role="button" aria-expanded={open} aria-haspopup="true" onClick={e => { e.preventDefault(); setOpen(!open); }}>{text}</A>
    <ul className={'dropdown-menu' + (open ? ' show' : '')} data-bs-popper="static">{children}</ul>
  </li>;
}
const Item = ({ href, bold, children }) => <li><A className={'dropdown-item' + (bold ? ' fw-bold' : '')} href={href}>{children}</A></li>;

function SideMenu({ open, close }) {
  const { cats, site } = useShared(), ref = useRef(null), btn = useRef(null);
  useDismiss(open, close, ref);
  useEffect(() => { document.body.style.overflow = open ? 'hidden' : ''; if (open) { btn.current.focus(); } return () => { document.body.style.overflow = ''; }; }, [open]);
  return <>
    <div className={'offcanvas offcanvas-start' + (open ? ' show' : '')} id="menu" ref={ref} role="dialog" aria-label="Menu" aria-hidden={!open} inert={!open}>
      <div className="offcanvas-header"><strong className="h3 m-0">Menu</strong><button type="button" className="btn-close" ref={btn} aria-label="Close" onClick={close} /></div>
      <div className="offcanvas-body pt-0">
        <A href="">Home</A><A href="shop">Shop</A>{cats.map(c => <A key={c.slug} className="sub" href={'category/' + c.slug}>{c.name}</A>)}<A className="sub" href="build-kit">Build your own kit</A>
        <A href="pandit-ji">Pandit Ji</A>{PANDIT.map(([n, l]) => <A key={l} className="sub" href={l}>{n}</A>)}
        <A href="panchang">Panchang</A><A href="track-order">Track order</A><A href="about">About us</A><A href="contact">Contact</A><A href={'tel:+91' + site.phone}>Call {site.phone}</A>
      </div>
    </div>
    {open && <div className="offcanvas-backdrop show" />}
  </>;
}

export function PanchangRows({ x }) {
  return <table className="spec"><tbody>
    <tr><th>Vaar</th><td>{x.vaar}</td></tr><tr><th>Maas</th><td>{x.maas}, {x.paksha} paksha</td></tr>
    <tr><th>Tithi</th><td>{x.tithi} ({x.tithiHi})<br /><span className="small muted">till {x.tithiEnd}</span></td></tr>
    <tr><th>Nakshatra</th><td>{x.nakshatra}<br /><span className="small muted">till {x.nakshatraEnd}</span></td></tr>
    <tr><th>Yog, karan</th><td>{x.yog}, {x.karan}</td></tr><tr><th>Chandra rashi</th><td>{x.moonRashi}</td></tr>
    <tr><th>Suryoday</th><td>{x.sunrise}</td></tr><tr><th>Suryast</th><td>{x.sunset}</td></tr>{x.vrat.length > 0 && <tr><th>Vrat</th><td><b>{x.vrat.join(', ')}</b></td></tr>}
  </tbody></table>;
}

function Rashifal({ d, phone }) {
  const [r, setR] = useState(() => { try { return Number(localStorage.getItem('rashi')) || 0; } catch { return 0; } });
  const pick = e => { setR(Number(e.target.value)); try { localStorage.setItem('rashi', e.target.value); } catch { /* private mode */ } };
  return <><h3>Aaj ka Rashifal</h3><label className="form-label" htmlFor="js-rashi">Apni rashi chunein</label><select id="js-rashi" className="form-select" value={r} onChange={pick}>{P.RASHI.map((n, i) => <option key={n} value={i}>{n}</option>)}</select>
    <p className="mt-3" id="js-rf">{P.rashifal(d.moonRashiIndex, r)}</p><p className="small muted">Chandra aaj {d.moonRashi} rashi mein hain. {P.tip(d.weekday)}</p>
    <p className="small mb-0">Ye saamanya margdarshan hai. Poori kundli ke liye consult karein: <a href={'tel:+91' + phone}>{phone}</a></p></>;
}

function Dock({ d }) {
  const { site } = useShared(), [open, setOpen] = useState(''), ref = useRef(null);
  useDismiss(open, () => setOpen(''), ref);
  const hover = k => { if (matchMedia('(hover:hover)').matches) { setOpen(k); } };
  return <div ref={ref}>
    <div className="dock">{[['panchang', 'Panchang'], ['rashifal', 'Rashifal']].map(([k, t]) => <button key={k} type="button" data-dock={k} aria-expanded={open === k} onPointerEnter={e => { if (e.pointerType === 'mouse') { hover(k); } }} onClick={e => setOpen(open === k && e.detail === 0 ? '' : k)}>{t}</button>)}
      <a className="wa" href={waLink(site.whatsapp || site.phone, `Namaste! Mujhe ${site.site_name} se madad chahiye.`)} target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><Icon n="whatsapp" /></a></div>
    <div className="dock-panel" id="js-dock-panel" hidden={!open || !d}>{open && d && <button type="button" className="btn-close float-end" aria-label="Close" onClick={() => setOpen('')} />}
      {d && open === 'panchang' && <><h3>Aaj ka Panchang</h3><p className="small muted mb-2">Lucknow ke liye</p><PanchangRows x={d} /><A className="btn btn-line btn-sm mt-3" href="panchang">Poora calendar dekhein</A></>}
      {d && open === 'rashifal' && <Rashifal d={d} phone={site.phone} />}</div>
  </div>;
}

export default function SiteLayout({ children }) {
  const { shared } = useApp().data, { site, cats, path, user, crumbs, collections } = shared;
  const [menu, setMenu] = useState(false), [day, setDay] = useState(null);
  useEffect(() => { setDay(P.day(...P.today())); }, []);
  const on = (...l) => l.some(p => path.startsWith(p)), gifts = useMemo(() => GIFTS.filter(g => collections.includes(g[1])), [collections]);
  const { visit } = useApp();
  const search = e => { e.preventDefault(); visit(e.currentTarget.action + '?' + new URLSearchParams(new FormData(e.currentTarget))); };
  return <>
    <a className="skip" href="#main">Skip to content</a>
    {site.announcement && <div className="announce">{site.announcement}</div>}
    <header className="head"><div className="container head-row">
      <A className="brand" href=""><img src={site.logo} width="480" height="380" alt={site.site_name + ', home'} /></A>
      <form className="search" action={shared.base + '/shop'} role="search" onSubmit={search}><input key={shared.query.q || ''} type="search" name="q" defaultValue={shared.query.q || ''} placeholder="Diya, havan kund, tulsi…" aria-label="Search products" /><button aria-label="Search"><Icon n="search" /></button></form>
      <div className="tools">
        <a className="tool tool-wide" href={'tel:+91' + site.phone}><Icon n="telephone" />Call us</a>
        <A className="tool" href={user ? { admin: 'admin', pandit: 'pandit' }[user.role] || 'account' : 'login'}><Icon n="person" />{user ? 'Account' : 'Login'}</A>
        {(!user || user.role === 'customer') && <A className="tool" href="account/wishlist"><Icon n="heart" />Wishlist</A>}
        <A className="tool" href="cart"><Icon n="bag" />Cart<b className="js-count" hidden={!shared.cart}>{shared.cart}</b></A>
      </div>
    </div></header>
    <nav className="mainnav" aria-label="Main"><div className="container">
      <button className="nav-toggle" type="button" aria-expanded={menu} aria-controls="menu" onClick={e => { e.stopPropagation(); setMenu(true); }}><Icon n="list" /> Menu</button>
      <A className="nav-toggle text-decoration-none" href="book-pandit">Book Pandit Ji</A>
      <ul className="nav menu">
        <li><A className={'nav-link' + (path === '/' ? ' on' : '')} href="">Home</A></li>
        <Drop text="Shop" href="shop" on={on('/shop', '/category')}><Item href="shop" bold>All products</Item>{cats.map(c => <Item key={c.slug} href={'category/' + c.slug}>{c.name}</Item>)}<li><hr className="dropdown-divider" /></li><Item href="categories">All categories</Item><Item href="build-kit">Build your own kit</Item></Drop>
        {cats[0] && <li><A className={'nav-link' + (path === '/category/' + cats[0].slug ? ' on' : '')} href={'category/' + cats[0].slug}>{cats[0].name}</A></li>}
        <Drop text="Pandit Ji" href="pandit-ji" on={on('/pandit', '/find-pandit', '/pooja-services', '/book-pandit')}><Item href="pandit-ji" bold>Pandit Ji home</Item>{PANDIT.map(([n, l]) => <Item key={l} href={l}>{n}</Item>)}</Drop>
        {collections.includes('plants') && <li><A className="nav-link" href="collections/plants">Plants</A></li>}
        {gifts.length > 0 && <Drop text="Gifts and celebration" href="shop">{gifts.map(([n, l]) => <Item key={l} href={'collections/' + l}>{n}</Item>)}</Drop>}
        <li><A className={'nav-link' + (on('/about') ? ' on' : '')} href="about">About us</A></li>
        <li><A className={'nav-link' + (on('/contact') ? ' on' : '')} href="contact">Contact</A></li>
      </ul>
    </div></nav>
    <SideMenu open={menu} close={() => setMenu(false)} />
    {shared.home && <div className="today"><div className="container" id="js-today">{day ? <><span><b>Aaj:</b> {day.maas} {day.paksha} {day.tithi}</span><span><b>Nakshatra:</b> {day.nakshatra}</span><span><b>Suryoday:</b> {day.sunrise}</span>{day.vrat.length > 0 && <span><b>Vrat:</b> {day.vrat.join(', ')}</span>}</> : <span>&nbsp;</span>}</div></div>}
    <main id="main" tabIndex={-1}>
      {crumbs.length > 0 && <nav className="container crumbs" aria-label="Breadcrumb"><A href="">Home</A>{crumbs.map(([n, l], i) => <Fragment key={i}><span>/</span>{l !== '' ? <A href={l}>{n}</A> : n}</Fragment>)}</nav>}
      <Flash />
      {children}
    </main>
    <footer className="foot"><div className="container">
      <div className="foot-grid">
        <div><A className="logo-panel" href=""><img src={site.logo} width="480" height="380" alt={site.site_name} loading="lazy" /></A><p className="mt-3 mb-0">{site.tagline}</p>
          <div className="social">{['facebook', 'instagram', 'youtube', 'linkedin'].map(s => site[s] && <a key={s} href={site[s]} rel="noopener" target="_blank" aria-label={s[0].toUpperCase() + s.slice(1)}><Icon n={s} /></a>)}<a href={waLink(site.whatsapp || site.phone)} rel="noopener" target="_blank" aria-label="WhatsApp"><Icon n="whatsapp" /></a></div></div>
        <div><h2>Shop</h2><ul>{cats.slice(0, 8).map(c => <li key={c.slug}><A href={'category/' + c.slug}>{c.name}</A></li>)}</ul></div>
        <div><h2>Help</h2><ul>{[['Track order', 'track-order'], ['FAQ', 'faq'], ['Shipping and delivery', 'page/shipping-delivery-policy'], ['Refund and cancellation', 'page/refund-cancellation-policy'], ['Contact us', 'contact'], ['Book a Pandit', 'book-pandit'], ['Become a Pandit partner', 'pandit/register']].map(([n, l]) => <li key={l}><A href={l}>{n}</A></li>)}</ul></div>
        <div><h2>Talk to us</h2><p className="mb-1"><a href={'tel:+91' + site.phone}><Icon n="telephone" /> {site.phone}</a></p>{site.contact_email && <p className="mb-1"><a href={'mailto:' + site.contact_email}><Icon n="envelope" /> {site.contact_email}</a></p>}{site.address && <p className="mb-1"><Nl t={site.address} /></p>}<p>{site.hours}</p></div>
      </div>
      <div className="legal"><span>© {shared.today.slice(0, 4)} {site.site_name}</span><A href="page/terms-conditions">Terms and conditions</A><A href="page/privacy-policy">Privacy policy</A><A href="page/disclaimer">Disclaimer</A></div>
    </div></footer>
    <Dock d={day} />
  </>;
}
