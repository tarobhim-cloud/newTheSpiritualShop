// Shared helpers and small components used by every page.
import { createContext, Fragment, useContext, useEffect, useRef, useState } from 'react';

/* ---------- Plain helpers ---------- */

let base = '';
export const setBase = b => { base = b; };
export const url = (p = '') => (/^(https?:|mailto:|tel:|#|\?)/i.test(p) ? p : base + '/' + p.replace(/^\/+/, ''));
export const img = (p, fallback = 'assets/img/art/diya.svg') => url(p || fallback);
export const PANDIT_IMG = 'assets/img/art/pandit.svg';
export const HAVAN_IMG = 'assets/img/art/havan.svg';

export function money(v) {
  const n = Math.round((Number(v) || 0) * 100 + 1e-7) / 100;
  let [i, d] = Math.abs(n).toFixed(2).split('.');
  if (i.length > 3) { i = i.slice(0, -3).replace(/\B(?=(\d{2})+$)/g, ',') + ',' + i.slice(-3); }
  return (n < 0 ? '-' : '') + '₹' + i + (d === '00' ? '' : '.' + d);
}

const MON = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
export const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
/** Formats a database date or time with PHP's letters. The server's own clock time is shown as it is. */
export function dt(v, f = 'd M Y') {
  if (!v) { return '-'; }
  const [, y, m, d] = String(v).match(/^(\d{4})-(\d\d)-(\d\d)/) || [];
  const [, h = 0, mi = '00', s = '00'] = String(v).match(/(\d\d):(\d\d)(?::(\d\d))?/) || [];
  const wd = y ? DAYS[new Date(Date.UTC(y, m - 1, d)).getUTCDay()] : '';
  const map = { d, D: wd.slice(0, 3), M: y ? MON[m - 1].slice(0, 3) : '', F: y ? MON[m - 1] : '', Y: y, g: h % 12 || 12, i: mi, s, A: h < 12 ? 'AM' : 'PM' };
  return f.replace(/[dDMFYgisA]/g, c => map[c]);
}
export const label = s => String(s ?? '').replace(/_/g, ' ').replace(/\b[a-z]/g, c => c.toUpperCase());
export const waLink = (n, text) => { const d = String(n).replace(/\D/g, ''); return 'https://wa.me/' + (d.length === 10 ? '91' + d : d) + (text ? '?text=' + encodeURIComponent(text) : ''); };
export const cut = (s, n) => { s = String(s ?? ''); return s.length > n ? s.slice(0, n - 1) + '…' : s; };
export const hours = m => Math.round(m / 6) / 10;
export const has = v => v !== null && v !== undefined && v !== '' && v !== false && Number(v) !== 0; // true for non-empty text and non-zero numbers
export const qs = o => new URLSearchParams(Object.entries(o).filter(([, v]) => v !== '' && v != null)).toString();

/* ---------- App context ---------- */

export const Ctx = createContext(null);
export const useApp = () => useContext(Ctx);
export const useShared = () => useContext(Ctx).data.shared;
export const useSite = () => useShared().site;
export const useQuery = () => { const q = useShared().query; return k => q[k] ?? ''; };
/** What the visitor typed before a form came back with an error. */
export const useOld = () => { const o = useShared().old; const f = (k, d = '') => (typeof o[k] === 'string' ? o[k] : d ?? ''); f.all = o; f.any = Object.keys(o).length > 0; return f; };

/** Small JSON calls: cart, wishlist, PIN code, booking times. */
export async function api(path, body) {
  const r = await fetch(url(path), { method: body ? 'POST' : 'GET', body, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
  return r.json();
}

/* ---------- Text and marks ---------- */

export const A = ({ href, ...p }) => <a href={url(href)} {...p} />;
export const Icon = ({ n }) => <i className={'bi bi-' + n} aria-hidden="true" />;
const TONE = {};
'paid delivered completed approved active accepted confirmed verified sent answered payment_successful'.split(' ').forEach(k => { TONE[k] = 'ok'; });
'pending under_review pending_payment unpaid created booking_requested refund_initiated refund_pending requested initiated rescheduled open new in_payout queued partially_refunded'.split(' ').forEach(k => { TONE[k] = 'warn'; });
'cancelled failed rejected suspended inactive revoked reversed'.split(' ').forEach(k => { TONE[k] = 'bad'; });
export const Badge = ({ s }) => <span className={'tag tag-' + (TONE[s] || 'info')}>{label(s)}</span>;
export function Stars({ r }) {
  r = Number(r);
  return <span className="stars" role="img" aria-label={r.toFixed(1) + ' out of 5'}>{[1, 2, 3, 4, 5].map(i => <Icon key={i} n={r >= i - 0.25 ? 'star-fill' : r >= i - 0.75 ? 'star-half' : 'star'} />)}</span>;
}
/** Text with its line breaks. */
export const Nl = ({ t }) => String(t ?? '').split(/\r?\n/).map((l, i) => <Fragment key={i}>{i > 0 && <br />}{l}</Fragment>);
/** HTML that the server has already cleaned (admin's own page and product text). */
export const Html = ({ h, className = 'prose' }) => <div className={className} dangerouslySetInnerHTML={{ __html: h || '' }} />;
export const Empty = ({ children }) => <div className="empty">{children}</div>;

export function Pager({ list }) {
  const { query } = useShared();
  const { page, pages } = list;
  if (pages < 2) { return null; }
  const link = (n, t, on = true) => <li key={t} className={'page-item' + (n === page ? ' active' : '') + (on ? '' : ' disabled')}><a className="page-link" href={'?' + qs({ ...query, page: n })}>{t}</a></li>;
  const near = [];
  for (let i = Math.max(1, page - 2); i <= Math.min(pages, page + 2); i++) { near.push(link(i, String(i))); }
  return <nav aria-label="Pages"><ul className="pagination flex-wrap">{link(Math.max(1, page - 1), 'Previous', page > 1)}{near}{link(Math.min(pages, page + 1), 'Next', page < pages)}</ul></nav>;
}

/** Table with a heading row. A heading that starts with ">" is right-aligned. */
export function Table({ head, rows, none, children, className }) {
  return <div className="tbl"><table className={className}>
    {head && <thead><tr>{head.map((h, i) => (typeof h === 'string' && h[0] === '>' ? <th key={i} className="r">{h.slice(1)}</th> : <th key={i}>{h}</th>))}</tr></thead>}
    <tbody>{rows.map(children)}{!rows.length && none && <tr><td className="none" colSpan={head?.length}>{none}</td></tr>}</tbody>
  </table></div>;
}
export const Card = ({ title, children, ...p }) => <div className="card-x" {...p}>{title && <h2>{title}</h2>}{children}</div>;
export const Title = ({ t, children }) => <div className="ttl"><h1>{t}</h1>{children}</div>;
export const Dl = ({ rows }) => <dl className="dl">{rows.filter(r => r && r[1] !== '' && r[1] != null).map(([k, v]) => <Fragment key={k}><dt>{k}</dt><dd>{v}</dd></Fragment>)}</dl>;
export const Sum = ({ rows, className = 'sum' }) => <table className={className}><tbody>{rows.filter(Boolean).map(([k, v, tot], i) => <tr key={i} className={tot ? 'tot' : undefined}><td>{k}</td><td>{v}</td></tr>)}</tbody></table>;

/* ---------- Forms ---------- */

/** Sends itself without a page reload. A field left as typed after an error keeps its value. */
export function Form({ action, method = 'post', children, onSubmit, ...p }) {
  const { data, visit } = useApp();
  const busy = useRef(false);
  const submit = async e => {
    onSubmit?.(e);
    if (e.defaultPrevented) { return; }
    const b = e.nativeEvent.submitter;
    if (b && 'native' in b.dataset) { return; } // file exports download in the normal way
    e.preventDefault();
    if (busy.current) { return; }
    const f = e.currentTarget, fd = new FormData(f), to = action === undefined ? location.pathname + (method === 'get' ? '' : location.search) : url(action);
    if (b?.name) { fd.append(b.name, b.value); }
    busy.current = true;
    f.setAttribute('aria-busy', 'true');
    try {
      if (method === 'get') { const q = qs(Object.fromEntries(fd)); await visit(to + (q ? '?' + q : ''), { keep: true }); }
      else { await visit(to, { body: fd }); }
    } finally { busy.current = false; f.removeAttribute('aria-busy'); }
  };
  return <form action={action === undefined ? undefined : url(action)} method={method} onSubmit={submit} {...p}>{method === 'post' && <input type="hidden" name="_csrf" value={data.shared.csrf} readOnly />}{children}</form>;
}
export const Hidden = ({ n, v }) => <input type="hidden" name={n} value={v ?? ''} readOnly />;
/** Button; `ask` shows a question first. */
export const Btn = ({ ask, className = 'btn-primary', ...p }) => <button className={'btn ' + className} data-ask={ask} onClick={ask ? e => { if (!confirm(ask)) { e.preventDefault(); } } : undefined} {...p} />;
export const autoSubmit = e => e.target.form.requestSubmit();

/** Label with an input, textarea or select. `raw` ignores previously typed text. */
export function F({ id, n, l, v, req, help, col = 'mb-3', type = 'text', rows, options, raw, className = '', children, labelClass = '', ...p }) {
  const old = useOld();
  const value = raw || type === 'password' || type === 'file' ? v : old(n, v);
  const common = { id, name: n, required: req || undefined, defaultValue: type === 'file' ? undefined : value ?? '', ...p };
  const cls = (options || children ? 'form-select' : 'form-control') + (className ? ' ' + className : '');
  const input = options || children ? <select className={cls} {...common}>{children}{options?.map(o => { const [k, t] = Array.isArray(o) ? o : [o, o]; return <option key={k} value={k}>{t}</option>; })}</select>
    : rows ? <textarea className={cls} rows={rows} {...common} /> : <input className={cls} type={type} {...common} />;
  return <div className={col || undefined}>{l && <label className={'form-label' + (req ? ' req' : '') + labelClass} htmlFor={id}>{l}</label>}{input}{help && <p className="form-text mb-0">{help}</p>}</div>;
}
export const Check = ({ id, n, l, on, req, v = '1', col = 'form-check', type = 'checkbox', ...p }) => <div className={col}><input className="form-check-input" type={type} id={id} name={n} value={v} required={req || undefined} defaultChecked={!!on} {...p} /><label className="form-check-label" htmlFor={id}>{l}</label></div>;
/** On after an error only if it was ticked, otherwise as saved. */
export const useTicked = () => { const old = useOld(); return (k, saved) => (old.any ? k in old.all : has(saved)); };
export const Sel = ({ v, options, ...p }) => <select className="form-select" defaultValue={v ?? ''} {...p}>{options.map(o => { const [k, t] = Array.isArray(o) ? o : [o, label(o)]; return <option key={k} value={k}>{t}</option>; })}</select>;
/** Options of a category tree: [id, name, depth, hidden]. */
export const treeOptions = t => t.map(([id, name, depth, hidden]) => [id, '\u00a0\u00a0\u00a0'.repeat(depth) + (depth ? '↳ ' : '') + name + (hidden ? ' (hidden)' : '')]);

export const STATES = ['Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jharkhand', 'Karnataka', 'Kerala', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal', 'Andaman and Nicobar Islands', 'Chandigarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Jammu and Kashmir', 'Ladakh', 'Lakshadweep', 'Puducherry'];
export const stateOptions = [['', 'Select state'], ...STATES];

export const AddressFields = ({ a = {}, ids = 'ad', lab = 'Address', ...pin }) => <>
  <F col="col-12" id={ids + 1} n="address" l={lab} rows={2} req v={a?.address} autoComplete="street-address" />
  <F col="col-md-4" id={ids + 2} n="city" l="City" req v={a?.city} autoComplete="address-level2" />
  <F col="col-md-5" id={ids + 3} n="state" l="State" req v={a?.state} options={stateOptions} />
  <F col="col-md-3" id={ids + 4} n="pincode" l="PIN code" req v={a?.pincode} inputMode="numeric" maxLength={6} pattern="[1-9][0-9]{5}" autoComplete="postal-code" {...pin} />
</>;
export const NewPassword = ({ l = 'Password' }) => <><div className="row g-3">
  <F col="col-sm-6" id="np1" n="password" l={l} type="password" req minLength={8} maxLength={72} autoComplete="new-password" />
  <F col="col-sm-6" id="np2" n="password_confirm" l="Confirm password" type="password" req minLength={8} maxLength={72} autoComplete="new-password" />
</div><p className="form-text mb-0">At least 8 characters, with letters and numbers.</p></>;
export const PasswordCard = ({ action }) => <Card title="Change password"><Form action={action}><Hidden n="action" v="password" /><F id="cp" n="current" l="Current password" type="password" req autoComplete="current-password" /><NewPassword l="New password" /><Btn className="btn-line mt-3">Change password</Btn></Form></Card>;

/** Copies a saved address into the form. */
export function AddressPicker({ list, blank, onPick }) {
  const pick = e => {
    const a = list.find(x => String(x.id) === e.target.value), f = e.target.form.elements;
    if (!a) { return; }
    ['name', 'phone', 'address', 'city', 'state', 'pincode'].forEach(k => { if (f[k]) { f[k].value = a[k]; } });
    onPick?.(a.pincode);
  };
  return <div className="mb-3"><label className="form-label" htmlFor="sa">{blank ? 'Use a saved address' : 'Saved addresses'}</label><select className="form-select js-address" id="sa" onChange={pick}>{blank && <option value="">Choose</option>}{list.map(x => <option key={x.id} value={x.id}>{`${x.label}: ${x.address}, ${x.city} ${x.pincode}`}</option>)}</select></div>;
}

/** Date field with the free times of a pandit for that day. */
export function Slots({ pandit, service, booking, className = 'mb-3', idle, ...p }) {
  const old = useOld();
  const [date, setDate] = useState(p.name ? old('date') : '');
  const [state, setState] = useState(null);
  useEffect(() => {
    if (!date) { setState(null); return undefined; }
    let live = true;
    setState('wait');
    api('api/slots?' + qs({ pandit, service, date, booking })).then(d => live && setState(d.slots || []), () => live && setState('error'));
    return () => { live = false; };
  }, [date, pandit, service, booking]);
  return <>
    <input className={'form-control ' + className} style={{ maxWidth: 220 }} type="date" id="js-date" value={date} onChange={e => setDate(e.target.value)} {...p} />
    <div id="js-slots" className="mb-3" aria-live="polite">
      {state === null && idle && <span className="muted">{idle}</span>}
      {state === 'wait' && <span className="muted">Checking free times…</span>}
      {state === 'error' && 'Could not load times. Please try again.'}
      {Array.isArray(state) && (state.length ? <div className="opts">{state.map(s => <label key={date + s.value}><input type="radio" name="time" required value={s.value} defaultChecked={s.value === old('time')} /><span>{s.label}</span></label>)}</div> : <span className="text-danger">No free time on this day. Please try another date.</span>)}
    </div>
  </>;
}

/* ---------- Shared blocks ---------- */

export const History = ({ rows }) => <ol className="track">{rows.map((h, i) => <li key={i}><strong>{label(h.status)}</strong> <span className="small muted">{dt(h.created_at, 'd M Y, g:i A')}{h.name ? ', ' + h.name : ''}</span>{h.note && <><br /><span className="small">{h.note}</span></>}</li>)}</ol>;
export const Refunds = ({ rows }) => rows.length > 0 && <Card title="Refunds">{rows.map(r => <p key={r.refund_no} className="mb-2"><strong>{money(r.amount)}</strong> <Badge s={r.status} /><br /><span className="small muted">{r.refund_no}, {dt(r.created_at)}{r.admin_note ? '. ' + r.admin_note : ''}</span></p>)}</Card>;
export const Reviews = ({ rows }) => <>{rows.map((r, i) => <div key={i} className="border-bottom py-3"><Stars r={r.rating} /> <strong>{r.title}</strong><p className="mb-1"><Nl t={r.comment} /></p><span className="small muted">{r.name}, {dt(r.created_at)}</span></div>)}{!rows.length && <p className="muted">No reviews yet.</p>}</>;
export function ReviewForm({ n, v }) {
  return <Form action="account/reviews"><Hidden n={n} v={v} />
    <div className="star-in" role="radiogroup" aria-label="Rating">{[5, 4, 3, 2, 1].map(i => <Fragment key={i}><input type="radio" id={'st' + i} name="rating" value={i} required /><label htmlFor={'st' + i} title={i + ' stars'}>★<span className="visually-hidden">{i} stars</span></label></Fragment>)}</div>
    <F col="mb-2" id="rt" n="title" l="Title" maxLength={120} /><F id="rc" n="comment" l="Your experience" rows={3} maxLength={1500} /><Btn>Send review</Btn></Form>;
}
export const KitRow = ({ p, qty }) => <div className="kit-row"><img src={img(p.image)} alt="" loading="lazy" /><div className="flex-grow-1"><A href={'product/' + p.slug}><strong>{p.name}</strong></A><div className="price">{money(p.selling_price)}</div></div><input className="form-control" type="number" name={`items[${p.id}]`} defaultValue={qty} min="0" max={Math.min(99, p.stock)} aria-label={'Quantity of ' + p.name} /></div>;
export function Samagri({ products }) {
  const simple = products.filter(p => !has(p.variant_count) && p.type === 'physical' && p.stock > 0);
  return simple.length > 0 && <Form action="cart/add-many" className="box">{simple.map(p => <KitRow key={p.id} p={p} qty={1} />)}<Btn className="btn-primary mt-3">Add samagri to cart</Btn></Form>;
}

export function WishButton({ id, on, className, children, ...p }) {
  const { data, toast } = useApp();
  const [saved, setSaved] = useState(!!on);
  const toggle = async e => {
    e.preventDefault();
    try {
      const d = await api('account/wishlist', new FormData(e.currentTarget));
      if (d.login) { location.href = d.login; return; }
      if (d.ok) { setSaved(d.on); }
      toast(d.ok ? d.message : d.error, !d.ok);
    } catch { toast('Please check your internet connection and try again.', true); }
  };
  return <form className="js-wish" method="post" action={url('account/wishlist')} onSubmit={toggle}><Hidden n="_csrf" v={data.shared.csrf} /><Hidden n="product" v={id} /><button className={className + (saved ? ' on' : '')} aria-pressed={saved} {...p}><Icon n={saved ? 'heart-fill' : 'heart'} />{children}</button></form>;
}
/** Adds to the cart in place. A button named "buy" goes to checkout instead. */
export function CartForm({ id, children, ...p }) {
  const { data, visit, toast, setCart } = useApp();
  const add = async e => {
    e.preventDefault();
    const b = e.nativeEvent.submitter, fd = new FormData(e.currentTarget);
    if (b?.name === 'buy') { fd.append('buy', '1'); visit(url('cart/add'), { body: fd }); return; }
    try {
      const d = await api('cart/add', fd);
      if (d.ok) { setCart(d.count); }
      toast(d.ok ? d.message : d.error, !d.ok, d.ok);
    } catch { toast('Please check your internet connection and try again.', true); }
  };
  return <form method="post" action={url('cart/add')} onSubmit={add} {...p}><Hidden n="_csrf" v={data.shared.csrf} /><Hidden n="product" v={id} />{children}</form>;
}
export const priceOf = p => Number(has(p.variant_count) ? p.variant_min : p.selling_price);
export const priceText = v => (Number(v) > 0 ? money(v) : 'Free');

export function ProductCard({ p }) {
  const price = priceOf(p), many = has(p.variant_count), stock = p.type !== 'physical' || Number(many ? p.variant_stock : p.stock) > 0;
  const off = !many && Number(p.regular_price) > price ? Math.round(100 - price / p.regular_price * 100) : 0, to = 'product/' + p.slug;
  return <article className="card-p">
    {off >= 1 ? <span className="flag">{off}% off</span> : has(p.is_new) && <span className="flag soft">New</span>}
    <WishButton id={p.id} className="heart" aria-label={`Save ${p.name} to wishlist`} />
    <A className="pic" href={to} tabIndex={-1} aria-hidden="true"><img src={img(p.image)} alt="" loading="lazy" width="400" height="400" /></A>
    <div className="in">
      <A className="name" href={to}>{p.name}</A>
      {has(p.rating_count) && <span className="small"><Stars r={p.rating_avg} /> <span className="muted">({p.rating_count})</span></span>}
      <div className="price">{many && <><span className="small fw-normal">From</span>{' '}</>}{priceText(price)}{off >= 1 && <del>{money(p.regular_price)}</del>}</div>
      {many ? <A className="btn btn-line" href={to}>Choose option</A> : !stock ? <button className="btn btn-line" disabled>Out of stock</button> : <CartForm id={p.id} className="js-add mt-auto"><button className="btn btn-primary">Add to cart</button></CartForm>}
    </div>
  </article>;
}
export const ProductGrid = ({ rows, className = 'grid' }) => <div className={className}>{rows.map(p => <ProductCard key={p.id} p={p} />)}</div>;

/** Turns plain text or HTML into formatted text with a small toolbar. The value travels in a hidden textarea. */
const TOOLS = [['Bold', 'bold'], ['Italic', 'italic'], ['Heading', 'formatBlock', 'h2'], ['Small heading', 'formatBlock', 'h3'], ['Paragraph', 'formatBlock', 'p'], ['Bullets', 'insertUnorderedList'], ['Numbers', 'insertOrderedList'], ['Link', 'createLink'], ['Clear', 'removeFormat']];
export function Editor({ id, n, l, v, req }) {
  const old = useOld(), start = old(n, v), ed = useRef(null), ta = useRef(null);
  const sync = () => { const e = ed.current; ta.current.value = e.textContent.trim() || e.querySelector('img') ? e.innerHTML : ''; };
  useEffect(() => {
    const e = ed.current;
    if (/<\w+/.test(start)) { e.innerHTML = start; } else { e.replaceChildren(...start.split(/\n+/).filter(Boolean).map(t => { const p = document.createElement('p'); p.textContent = t; return p; })); }
  }, []); // eslint-disable-line
  const run = (cmd, x) => { ed.current.focus(); if (cmd === 'createLink') { x = prompt('Link address'); if (!x) { return; } } document.execCommand(cmd, false, x); sync(); };
  return <div className="mb-3"><span className={'form-label d-block' + (req ? ' req' : '')}>{l}</span>
    <div className="rte-bar">{TOOLS.map(([t, c, x]) => <button key={t} type="button" onMouseDown={e => e.preventDefault()} onClick={() => run(c, x)}>{t}</button>)}</div>
    <div className="rte" ref={ed} contentEditable suppressContentEditableWarning role="textbox" aria-multiline="true" aria-label={l} onInput={sync} onPaste={e => { e.preventDefault(); document.execCommand('insertText', false, e.clipboardData.getData('text/plain')); }} />
    <textarea id={id} name={n} ref={ta} hidden defaultValue={start} /></div>;
}

export const Flash = () => { const { flash } = useShared(); return flash.length > 0 && <div className="container pt-3" role="status">{flash.map(([t, m], i) => <div key={i} className={'alert alert-' + ({ error: 'danger', success: 'success' }[t] || 'info')}>{m}</div>)}</div>; };
