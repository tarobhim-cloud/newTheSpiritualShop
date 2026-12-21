// Public website: shop, Pandit Ji, checkout, text pages, login and registration.
import { useEffect, useRef, useState } from 'react';
import { A, AddressFields, AddressPicker, api, autoSubmit, Badge, Btn, CartForm, Check, dt, DAYS, Empty, F, Form, has, HAVAN_IMG, Hidden, History, hours, Html, Icon, img, KitRow, money, NewPassword, Nl, Pager, PANDIT_IMG, priceText, ProductGrid, qs, ReviewForm, Reviews, Samagri, Slots, Stars, stateOptions, treeOptions, url, useApp, useOld, useQuery, useSite, waLink, WishButton } from '../core.jsx';
import { PanchangRows } from '../layout-site.jsx';
import * as P from '../panchang.js';
import { AvailabilityTable, PanditCats, PanditFields, PanditPrices } from '../pandit-fields.jsx';

const Phone = () => { const { phone } = useSite(); return <a href={'tel:+91' + phone}>{phone}</a>; };
const Page = ({ children }) => <div className="container page">{children}</div>;
const Ext = ({ href, children }) => <A href={href} target="_blank">{children}</A>;

/* ---------- Cards ---------- */

function PanditCard({ p, service }) {
  const to = 'pandits/' + p.slug;
  return <article className="card-pan">
    <img src={img(p.photo, PANDIT_IMG)} alt={p.name} loading="lazy" width="118" height="132" />
    {has(p.is_demo) && <div><span className="demo">Demo profile</span></div>}
    <h3 className="m-0"><A className="text-decoration-none" href={to}>{p.name}</A></h3>
    <div className="muted"><Icon n="geo-alt" /> {p.city} · {p.experience_years} years</div>
    {has(p.rating_count) && <div className="small"><Stars r={p.rating_avg} /> ({p.rating_count})</div>}
    <div className="small">{p.specialization}</div>
    {has(p.from_price) && <div><span className="small muted">{service ? 'Charge' : 'From'}</span> <span className="price">{money(p.from_price)}</span></div>}
    <div className="btns"><A className="btn btn-line btn-sm" href={to}>Profile</A><A className="btn btn-primary btn-sm" href={'book-pandit?' + qs({ pandit: p.id, service: service?.id })}>Book</A></div>
  </article>;
}
const PanditGrid = ({ rows, service }) => <div className="grid">{rows.map(p => <PanditCard key={p.id} p={p} service={service} />)}</div>;
const Service = ({ v }) => <A className="svc" href={'pooja-services/' + v.slug}><img src={img(v.image, HAVAN_IMG)} alt="" loading="lazy" /><span><b>{v.name}</b><span className="small muted">{v.duration_minutes >= 60 ? hours(v.duration_minutes) + ' hours' : v.duration_minutes + ' minutes'}</span><br />From {money(v.starting_price)}</span></A>;
const ServiceGrid = ({ rows }) => <div className="svc-grid">{rows.map(v => <Service key={v.id} v={v} />)}</div>;

/* ---------- Home ---------- */

function Hero({ banners }) {
  const [on, setOn] = useState(0), hold = useRef(false), n = banners.length;
  useEffect(() => {
    if (n < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) { return undefined; }
    const t = setInterval(() => { if (!hold.current && !document.hidden) { setOn(i => (i + 1) % n); } }, 6500);
    return () => clearInterval(t);
  }, [n]);
  if (!n) { return null; }
  const pause = v => () => { hold.current = v; };
  return <section className="hero carousel carousel-fade" id="hero" aria-label="Highlights" onMouseEnter={pause(true)} onMouseLeave={pause(false)} onFocus={pause(true)} onBlur={pause(false)}>
    <div className="carousel-inner">{banners.map((b, i) => {
      const H = i ? 'h2' : 'h1', light = b.theme === 'cream' || b.theme === 'gold';
      return <div key={b.id} className={'carousel-item' + (i === on ? ' active' : '')}><div className={'pane pane-' + b.theme}><div className="container">
        <div><H className="display h1">{b.title}</H><p>{b.subtitle}</p><div className="btns">
          {b.cta_text && <A className={'btn btn-lg ' + (light ? 'btn-primary' : 'btn-gold')} href={b.cta_link}>{b.cta_text}</A>}
          {b.cta2_text && <A className={'btn btn-lg ' + (light ? 'btn-line' : 'btn-ghost')} href={b.cta2_link}>{b.cta2_text}</A>}</div></div>
        <div className="arch"><img src={img(b.image, 'assets/img/art/thali.svg')} alt="" loading={i ? 'lazy' : undefined} fetchPriority={i ? undefined : 'high'} /></div>
      </div></div></div>;
    })}</div>
    {n > 1 && <><div className="carousel-indicators">{banners.map((b, i) => <button key={b.id} type="button" className={i === on ? 'active' : undefined} aria-current={i === on || undefined} aria-label={b.title} onClick={() => setOn(i)} />)}</div>
      <button className="carousel-control-prev" type="button" onClick={() => setOn((on + n - 1) % n)}><span className="carousel-control-prev-icon" aria-hidden="true" /><span className="visually-hidden">Previous</span></button>
      <button className="carousel-control-next" type="button" onClick={() => setOn((on + 1) % n)}><span className="carousel-control-next-icon" aria-hidden="true" /><span className="visually-hidden">Next</span></button></>}
  </section>;
}

function Section({ s }) {
  const site = useSite();
  const head = (link, text = 'View all') => <div className="sec-head"><div><h2>{s.title}</h2>{s.subtitle && <p>{s.subtitle}</p>}</div>{link && <A href={link}>{text}</A>}</div>;
  const n = s.items.length;
  switch (s.type) {
    case 'categories': return <>{head('categories', 'All categories')}<div className="cat-grid home-cats" style={{ '--n': n <= 9 ? Math.max(6, n) : Math.ceil(n / 2) }}>{s.items.map(c => <A key={c.id} className="cat-tile" href={'category/' + c.slug}><span className="pic"><img src={img(c.image)} alt="" loading="lazy" /></span>{c.name}</A>)}</div></>;
    case 'bestsellers': case 'featured': case 'new_arrivals': case 'category_products':
      return <>{head(s.link || { bestsellers: 'shop?show=best', new_arrivals: 'shop?show=new' }[s.type] || 'shop')}<ProductGrid rows={s.items} /></>;
    case 'poojas': return <>{head('pooja-services')}<ServiceGrid rows={s.items} /></>;
    case 'book_pandit': return <div className="band"><div><h2>{s.title}</h2><p className="fs-5">{s.subtitle}</p><div className="btns"><A className="btn btn-gold" href="book-pandit">Book Pandit Ji</A><A className="btn btn-ghost" href="pooja-services">See pooja services</A></div></div><div className="arch"><img src={img('assets/img/art/mandap.svg')} alt="" loading="lazy" /></div></div>;
    case 'pandits': return <>{head('find-pandit')}<PanditGrid rows={s.items} /></>;
    case 'reviews': return <>{head()}<div className="svc-grid">{s.items.map((r, i) => <blockquote key={i} className="quote m-0"><Stars r={r.rating} /><p className="my-2">{r.comment}</p><footer className="small muted">{r.name}, {r.item}</footer></blockquote>)}</div></>;
    case 'why_us': return <>{head()}<Html h={s.html} className="why" /></>;
    case 'founder': return <div className="founder"><div className="arch"><img src={img(site.founder_photo, 'assets/img/founder.webp')} alt={site.founder + ', founder'} loading="lazy" /></div><div><h2>{s.title}</h2><blockquote>{site.founder_quote}</blockquote><p className="mb-1 fw-bold">{site.founder}</p><p className="muted">{site.founder_role}</p><div className="btns"><A className="btn btn-primary" href="about">Know our story</A><a className="btn btn-line" href={'tel:+91' + site.phone}>Call {site.phone}</a></div></div></div>;
    case 'newsletter': return <>{head()}<Form className="news" action="newsletter"><input className="form-control" type="email" name="email" required placeholder="Your email" aria-label="Email" /><Btn>Subscribe</Btn></Form></>;
    default: return <>{head()}<Html h={s.html} /></>;
  }
}
const Home = ({ banners, sections }) => <><Hero banners={banners} />{sections.map((s, i) => <section key={i} className={'sec' + (i % 2 ? ' sec-alt' : '')}><div className="container"><Section s={s} /></div></section>)}</>;

/* ---------- Shop ---------- */

function Shop({ heading, intro, cat, subs, list }) {
  const q = useQuery(), { phone } = useSite();
  return <Page><h1>{heading}</h1>{intro && <p className="muted prose">{intro}</p>}
    {subs.length > 0 && <nav className="chips" aria-label="Categories">{subs.map(s => <A key={s.id} className={'chip' + (cat && cat.id === s.id ? ' on' : '')} href={'category/' + s.slug}>{s.name}</A>)}</nav>}
    <Form method="get" className="filters">{q('q') && <Hidden n="q" v={q('q')} />}{q('type') && <Hidden n="type" v={q('type')} />}
      <F raw col="" id="s1" n="sort" l="Sort by" v={q('sort')} onChange={autoSubmit} options={[['', 'Recommended'], ['new', 'Newest'], ['price', 'Price: low to high'], ['price-desc', 'Price: high to low'], ['rating', 'Rating']]} />
      <F raw col="" id="s2" n="show" l="Show" v={q('show')} onChange={autoSubmit} options={[['', 'Everything'], ['best', 'Best sellers'], ['new', 'New arrivals'], ['offers', 'Offers']]} />
      <F raw col="" id="s3" n="min" l="Price from" type="number" min="0" v={q('min')} /><F raw col="" id="s4" n="max" l="Price to" type="number" min="0" v={q('max')} />
      <Check id="s5" n="stock" l="In stock only" on={q('stock')} col="form-check pb-2" onChange={autoSubmit} /><Btn className="btn-line">Apply</Btn></Form>
    <p className="muted" aria-live="polite">{list.total} {list.total === 1 ? 'product' : 'products'}</p>
    {list.rows.length > 0 ? <><ProductGrid rows={list.rows} className="grid mb-4" /><Pager list={list} /></> : <Empty><Icon n="search" /><p className="mt-2 mb-3">Nothing here matches yet. Try another category, or ask us on {phone}.</p><A className="btn btn-primary" href="shop">See all products</A></Empty>}
  </Page>;
}

const Categories = ({ cats }) => <Page><h1>All categories</h1>{cats.map(c => <section key={c.slug} className="d-flex gap-4 py-4 border-bottom"><A className="cat-tile flex-shrink-0 d-none d-sm-block" style={{ width: 130 }} href={'category/' + c.slug} tabIndex={-1} aria-hidden="true"><span className="pic"><img src={img(c.image)} alt="" loading="lazy" /></span></A>
  <div><h2 className="h3"><A className="text-decoration-none" href={'category/' + c.slug}>{c.name}</A></h2>{c.text && <p className="muted">{c.text}</p>}{c.kids.length > 0 && <div className="chips mb-0">{c.kids.map(k => <A key={k.slug} className="chip" href={'category/' + k.slug}>{k.name}</A>)}</div>}</div></section>)}</Page>;

function PinCheck({ id }) {
  const [out, setOut] = useState(null);
  const check = async e => {
    e.preventDefault();
    try { const d = await api(`api/pincode/${encodeURIComponent(e.currentTarget.elements.pin.value)}?product=${id}`); setOut([d.ok, d.message || d.error]); } catch { setOut([false, 'Could not check this PIN code. Please try again.']); }
  };
  return <><form id="js-pin" onSubmit={check}><label className="form-label" htmlFor="pin">Check delivery</label><div className="d-flex gap-2"><input className="form-control" id="pin" name="pin" inputMode="numeric" maxLength={6} pattern="[1-9][0-9]{5}" required placeholder="PIN code" style={{ maxWidth: 160 }} /><Btn className="btn-line">Check</Btn></div></form><p id="js-pin-out" className={'small mb-0' + (out ? (out[0] ? ' text-success' : ' text-danger') : '')} role="status">{out?.[1]}</p></>;
}

function Product({ p, images, variants, attrs, reviews, related, can_review, wished, link }) {
  const site = useSite(), phys = p.type === 'physical', stockOf = v => !phys || v.stock > 0;
  const [vid, setVid] = useState((variants.find(stockOf) || variants[0])?.id), [pic, setPic] = useState(0), [share, setShare] = useState(false);
  useEffect(() => { setShare(!!navigator.share); }, []);
  const v = variants.find(x => x.id === vid) || p, price = Number(v.selling_price), reg = Number(v.regular_price), stock = Number(v.stock), ok = !phys || stock > 0;
  const spec = [...attrs];
  if (has(p.weight_grams)) { spec.push(['Weight', p.weight_grams >= 1000 ? p.weight_grams / 1000 + ' kg' : p.weight_grams + ' g']); }
  if (p.length_cm > 0) { spec.push(['Size', `${Number(p.length_cm)} × ${Number(p.width_cm)} × ${Number(p.height_cm)} cm`]); }
  spec.push(['SKU', p.sku]);
  return <Page>{!has(p.status) && <div className="alert alert-info">This product is inactive. Only admins can see this page.</div>}
    <div className="pdp">
      <div><div className="pdp-main"><img src={img(images[pic]?.path)} alt={images[pic]?.alt || p.name} fetchPriority="high" /></div>
        {images.length > 1 && <div className="thumbs">{images.map((im, i) => <button key={im.path} type="button" className={i === pic ? 'on' : ''} aria-label={'Photo ' + (i + 1)} onClick={() => setPic(i)}><img src={img(im.path)} alt="" loading="lazy" /></button>)}</div>}
        {p.video_url && <p className="mt-3"><a className="btn btn-line btn-sm" href={p.video_url} target="_blank" rel="noopener"><Icon n="play-circle" /> Watch video</a></p>}</div>
      <div><h1>{p.name}</h1>
        {has(p.rating_count) && <p><Stars r={p.rating_avg} /> <a href="#reviews">{p.rating_count} {Number(p.rating_count) === 1 ? 'review' : 'reviews'}</a></p>}
        <p className="fs-5">{p.short_description}</p>
        <div className="price" id="js-price" aria-live="polite">{priceText(price)}{reg > price && <><del>{money(reg)}</del><span className="off">{Math.round(100 - price / reg * 100)}% off</span></>}</div>
        <p className="small muted">{p.gst_rate > 0 ? (site.prices_include_gst !== '0' ? 'Includes GST' : `+ ${Number(p.gst_rate)}% GST at checkout`) : 'All taxes included'}{phys && '. Shipping is shown at checkout.'}</p>
        <CartForm id={p.id} className="js-add">
          {variants.length > 0 && <fieldset className="mb-3"><p className="form-label">Choose an option</p><div className="opts">{variants.map(x => <label key={x.id}><input type="radio" name="variant" value={x.id} required checked={x.id === vid} disabled={!stockOf(x)} onChange={() => setVid(x.id)} /><span>{x.name}</span></label>)}</div></fieldset>}
          {ok ? <><div className="d-flex flex-wrap gap-2 align-items-end mb-2">{phys && <div><label className="form-label" htmlFor="qty">Quantity</label><input className="form-control qty" id="qty" type="number" name="qty" defaultValue="1" min="1" max={Math.min(99, stock)} /></div>}<button className="btn btn-primary btn-lg"><Icon n="bag-plus" /> Add to cart</button><button className="btn btn-cta btn-lg" name="buy" value="1">Buy now</button></div>
            {phys && stock <= p.low_stock && <p className="text-danger fw-bold">Only {stock} left</p>}</> : <><p className="text-danger fw-bold fs-5">Out of stock</p><p>Call <Phone /> to ask when it is back.</p></>}
        </CartForm>
        <div className="d-flex flex-wrap gap-2 my-3"><WishButton id={p.id} on={wished} className="btn btn-line btn-sm"> Wishlist</WishButton><a className="btn btn-line btn-sm" target="_blank" rel="noopener" href={waLink(site.whatsapp || site.phone, `Namaste! Mujhe ${p.name} ke baare mein jaankari chahiye. ${link}`)}><Icon n="whatsapp" /> Ask on WhatsApp</a>{share && <button type="button" className="btn btn-line btn-sm" onClick={() => navigator.share({ title: p.name, url: link }).catch(() => {})}><Icon n="share" /> Share</button>}</div>
        {phys ? <div className="box mb-3"><PinCheck id={p.id} />{[p.shipping_info, p.packaging_note].filter(Boolean).map(t => <p key={t} className="small muted mb-0 mt-2">{t}</p>)}</div>
          : p.type === 'digital' ? <p className="box"><Icon n="cloud-arrow-down" /> Digital download. It opens in My Downloads as soon as your payment is confirmed.{has(p.download_limit) && ` You can download it ${p.download_limit} times.`}</p>
          : <p className="box"><Icon n="telephone" /> We will call you on your registered number to fix a time. Please add your birth date, and time and place if you know them, in the order note.</p>}
      </div>
    </div>
    <div className="split mt-5"><div><h2>About this product</h2><Html h={p.html} /></div><aside><div className="box"><h2>Details</h2><table className="spec"><tbody>{spec.map(([k, t]) => <tr key={k}><th scope="row">{k}</th><td>{t}</td></tr>)}</tbody></table></div></aside></div>
    <section id="reviews" className="mt-5"><h2>Customer reviews</h2><Reviews rows={reviews} />{can_review && <div className="box mt-3" style={{ maxWidth: 560 }}><h2>Write a review</h2><ReviewForm n="product" v={p.id} /></div>}</section>
    {related.length > 0 && <section className="mt-5"><h2 className="mb-3">You may also need</h2><ProductGrid rows={related} /></section>}
  </Page>;
}

const BuildKit = ({ items }) => <Page><h1>Build your own pooja kit</h1><p className="muted">Jo chahiye bas wahi chunein. Set the quantity of each item and add everything to your cart together.</p>
  {items.length > 0 ? <Form action="cart/add-many"><div className="box">{items.map(p => <KitRow key={p.id} p={p} qty={0} />)}</div><Btn className="btn-cta btn-lg mt-3">Add my kit to cart</Btn></Form> : <Empty>Items for your kit will be listed here soon.</Empty>}</Page>;

/* ---------- Cart and checkout ---------- */

const Coupon = ({ t }) => (t.coupon ? <Form action="cart/coupon" className="d-flex justify-content-between align-items-center mb-3"><span><Icon n="tag" /> <strong>{t.coupon}</strong> applied</span><Btn className="btn-sm btn-line" name="remove" value="1">Remove</Btn></Form>
  : <><Form action="cart/coupon" className="d-flex gap-2 mb-3"><input className="form-control" name="code" placeholder="Coupon code" aria-label="Coupon code" required /><Btn className="btn-line">Apply</Btn></Form>{t.coupon_error && <p className="small text-danger">{t.coupon_error}</p>}</>);
const Totals = ({ t, quote }) => <table className="sum mb-3"><tbody><tr><td>Items</td><td>{money(t.subtotal)}</td></tr>{t.discount > 0 && <tr><td>Discount</td><td>-{money(t.discount)}</td></tr>}{t.needs_shipping && <tr><td>Shipping</td><td id="js-ship">{quote ? quote.shipping : t.shipping > 0 ? money(t.shipping) : 'Free'}</td></tr>}{t.tax > 0 && !t.tax_included && <tr><td>GST</td><td>{money(t.tax)}</td></tr>}<tr className="tot"><td>Total</td><td id="js-total">{quote ? quote.total : money(t.total)}</td></tr>{t.tax > 0 && t.tax_included && <tr><td className="small muted" colSpan={2} style={{ textAlign: 'left' }}>Includes {money(t.tax)} GST</td></tr>}</tbody></table>;

function Cart({ t }) {
  const bad = t.items.some(i => i.short);
  return <Page><h1>Your cart</h1>{!t.items.length ? <Empty><Icon n="bag" /><p className="mt-2">Your cart is empty.</p><A className="btn btn-primary" href="shop">Start shopping</A></Empty>
    : <div className="split"><div>{t.items.map(i => { const p = i.product; return <div className="line" key={i.key}><img src={img(p.image)} alt="" /><div><A className="fw-bold text-decoration-none" href={'product/' + p.slug}>{p.name}</A>{i.variant && <div className="small muted">{i.variant.name}</div>}<div className="muted">{money(i.price)}{{ digital: ', digital download', service: ', consultation' }[p.type]}</div>{i.short && <div className="text-danger small">{i.stock ? `Only ${i.stock} left. Please reduce the quantity.` : 'Out of stock. Please remove it.'}</div>}
      <Form action="cart/update" className="d-flex gap-2 mt-2"><Hidden n="key" v={i.key} />{p.type === 'physical' && <input className="form-control qty js-auto" type="number" name="qty" defaultValue={i.qty} min="1" max={Math.max(1, Math.min(99, i.stock))} aria-label="Quantity" onChange={e => { if (e.target.value) { clearTimeout(e.target.t); const f = e.target.form; e.target.t = setTimeout(() => f.isConnected && f.requestSubmit(), 500); } }} />}<Btn className="btn-sm btn-line" name="remove" value="1" formNoValidate aria-label={'Remove ' + p.name}><Icon n="trash" /></Btn></Form></div><strong className="num">{money(i.line)}</strong></div>; })}</div>
      <aside className="box"><h2>Summary</h2><Coupon t={t} /><Totals t={t} />{t.needs_shipping && <p className="small muted">Shipping may change with your PIN code.</p>}{bad ? <button className="btn btn-cta btn-lg w-100" disabled>Fix quantities to continue</button> : <A className="btn btn-cta btn-lg w-100" href="checkout">Go to checkout</A>}</aside></div>}</Page>;
}

function Checkout({ t, addresses, u, form_key, can_pay }) {
  const a = addresses[0] || {}, { phone } = useSite(), [quote, setQuote] = useState(null), last = useRef('');
  const pin = async v => { if (!/^\d{6}$/.test(v)) { return; } last.current = v; try { const d = await api('checkout/quote?pincode=' + v); if (last.current === v) { setQuote(d); } } catch { /* the server checks again when the order is placed */ } };
  const err = quote ? quote.error : t.ship_error;
  return <Page><h1>Checkout</h1><div className="split"><Form className="box" id="co" action="checkout"><Hidden n="key" v={form_key} />
    <fieldset><legend>{t.needs_shipping ? 'Delivery details' : 'Your details'}</legend>
      {addresses.length > 0 && t.needs_shipping && <AddressPicker list={addresses} onPick={pin} />}
      <div className="row g-3"><F col="col-md-6" id="k1" n="name" l="Full name" req autoComplete="name" v={a.name || u.name} /><F col="col-md-6" id="k2" n="phone" l="Mobile number" req inputMode="tel" autoComplete="tel" v={a.phone || u.phone} />
        {t.needs_shipping && <><AddressFields a={a} ids="ka" onInput={e => pin(e.target.value)} /><div className="col-12"><Check id="sv" n="save_address" l="Save this address" on /></div></>}
        <F col="col-12" id="k7" n="note" l="Order note" rows={2} placeholder="Gift message, or birth details for a consultation" /><F col="col-md-6" id="k8" n="gst_number" l="GSTIN (only for a business invoice)" maxLength={15} /></div></fieldset>
    <p className="muted">Order updates go to <strong>{u.email}</strong>.</p>
    <Check col="form-check mb-3" id="ag" n="agree" req l={<>I accept the <Ext href="page/terms-conditions">terms</Ext>, <Ext href="page/refund-cancellation-policy">refund policy</Ext> and <Ext href="page/privacy-policy">privacy policy</Ext>.</>} />
    {!can_pay && <div className="alert alert-info">Online payment is being set up. Please call {phone} to place this order.</div>}
    <Btn className="btn-cta btn-lg" disabled={!can_pay}>{t.total > 0 ? 'Continue to payment' : 'Confirm order'}</Btn></Form>
    <aside className="box"><h2>Your order</h2>{t.items.map(i => <div key={i.key} className="d-flex justify-content-between gap-3 mb-2"><span>{i.product.name}{i.variant && ` (${i.variant.name})`} × {i.qty}</span><span className="num">{money(i.line)}</span></div>)}<hr /><Coupon t={t} /><Totals t={t} quote={quote} />{t.needs_shipping && <p id="js-quote" className={'small ' + (err ? 'text-danger' : 'muted')} role="status">{err || (quote ? quote.note : t.ship_note)}</p>}</aside></div></Page>;
}

const Pay = ({ r, last, gateways, purpose, hold }) => <Page><h1>Pay {money(r.pay)}</h1><div className="split"><div className="box"><h2>{purpose === 'order' ? 'Order' : 'Booking'} {r.no}</h2>
  {last?.status === 'failed' && last.gateway_message && <p className="muted">Last attempt: {last.gateway_message}</p>}
  {gateways.length > 0 ? <Form><p>Choose how you want to pay. UPI, cards, net banking and wallets are available on the next screen.</p>{gateways.map((g, i) => <label key={g.gateway} className="pay-opt"><input className="form-check-input m-0" type="radio" name="gateway" value={g.gateway} defaultChecked={!i} /><span><strong>{g.gateway === 'cashfree' ? 'Cashfree Payments' : 'Razorpay'}</strong>{g.environment !== 'production' && <> <span className="demo">Test mode, no real money</span></>}</span></label>)}<Btn className="btn-cta btn-lg mt-2"><Icon n="lock" /> Pay {money(r.pay)}</Btn></Form> : <p>Online payment is not available right now. Please call <Phone />.</p>}</div>
  <aside className="box">{purpose === 'booking' ? <><p><strong>{r.service_name}</strong><br />{dt(r.booking_date, 'D, d M Y')}, {dt(r.start_time, 'g:i A')}</p><p className="small muted">Your slot is held until {dt(r.hold_expires_at, 'g:i A')}.</p></> : <p>Your items are reserved for {hold} minutes.</p>}<p className="small muted mb-0">You pay on the gateway’s secure page. We never see your card, UPI PIN or bank details.</p></aside></div></Page>;

const SDK = { cashfree: ['Cashfree', 'https://sdk.cashfree.com/js/v3/cashfree.js'], razorpay: ['Razorpay', 'https://checkout.razorpay.com/v1/checkout.js'] };
const loadSdk = g => new Promise((yes, no) => {
  const [name, src] = SDK[g];
  if (window[name]) { yes(); return; }
  const s = document.createElement('script');
  s.src = src; s.onload = () => (window[name] ? yes() : no()); s.onerror = () => { s.remove(); no(); };
  document.head.append(s);
});
/** Opens the gateway's own checkout. Only public values reach this page; the server verifies every payment. */
function PayNow({ pay }) {
  const { visit, data } = useApp(), site = useSite(), started = useRef(false), [note, setNote] = useState('Please wait and do not close this page.'), [again, setAgain] = useState(false);
  const open = async () => {
    setAgain(false);
    const fail = () => { setNote('The payment window could not open. Check your connection or ad blocker, then try again.'); setAgain(true); };
    try {
      await loadSdk(pay.gateway);
      if (pay.gateway === 'cashfree') { const r = await window.Cashfree({ mode: pay.mode }).checkout({ paymentSessionId: pay.session, redirectTarget: '_self' }); if (r?.error) { fail(); } return; }
      new window.Razorpay({
        key: pay.key, order_id: pay.order, name: site.site_name, description: pay.no, theme: { color: '#8B1A1A' }, prefill: { name: pay.name, email: pay.email, contact: pay.phone },
        handler: r => { const f = new FormData(); Object.entries({ _csrf: data.shared.csrf, payment_no: pay.payment_no, razorpay_payment_id: r.razorpay_payment_id, razorpay_signature: r.razorpay_signature }).forEach(([k, v]) => f.append(k, v)); setNote('Checking your payment. Please do not close this page.'); visit(url('payment/razorpay'), { body: f }); },
        modal: { ondismiss: () => { setNote('You closed the payment window. No money has been taken.'); setAgain(true); } },
      }).open();
    } catch { fail(); }
  };
  useEffect(() => { if (!started.current) { started.current = true; open(); } }, []); // eslint-disable-line
  return <Page><Empty><h1>Opening secure payment</h1><p id="js-pay-note" role="status">{note}</p>{again && <button className="btn btn-cta btn-lg" id="js-pay-btn" type="button" onClick={open}>Open payment again</button>}<p className="mt-3"><A href={`pay/${pay.purpose}/${pay.no}`}>Choose another way to pay</A></p></Empty><div id="js-pay" hidden data-gateway={pay.gateway} data-mode={pay.mode} data-session={pay.session} data-key={pay.key} data-order={pay.order} data-payment={pay.payment_no} /></Page>;
}

function PayWait({ no, purpose, payment_no }) {
  const { visit } = useApp(), [slow, setSlow] = useState(false);
  useEffect(() => {
    let n = 0;
    const t = setInterval(async () => {
      if (++n > 20) { clearInterval(t); setSlow(true); return; }
      try { const d = await api('payment/status/' + payment_no); if (d.done) { clearInterval(t); visit(url('payment/return/' + payment_no)); } } catch { /* try again */ }
    }, 5000);
    return () => clearInterval(t);
  }, [payment_no, visit]);
  return <Page><Empty>{!slow && <div className="spinner-border text-warning" aria-hidden="true" />}<h1 className="mt-3">Checking your payment</h1><p id="js-wait-text" role="status">{slow ? 'Your bank is taking longer than usual. We will email you as soon as it is confirmed, so you can close this page.' : 'We are confirming it with the payment gateway. Please do not pay again.'}</p><p>Reference <strong>{no}</strong></p><A className="btn btn-line" href={'account/' + (purpose === 'order' ? 'orders/' : 'bookings/') + no}>See my {purpose}</A></Empty></Page>;
}

const Track = ({ o, history }) => <Page><h1>Track your order</h1><div className="split"><div>{o ? <div className="box"><h2>Order {o.order_no}</h2><p><Badge s={o.status} /></p>{o.tracking_no && <p><strong>{o.courier}</strong> tracking number <strong>{o.tracking_no}</strong>{o.tracking_url && <> <a href={o.tracking_url} target="_blank" rel="noopener">Track with courier</a></>}</p>}<History rows={history || []} /></div> : <p>Enter the order number from your confirmation email, for example TSS261221A1B2C3.</p>}</div>
  <aside className="box"><Form><F id="t1" n="order_no" l="Order number" required /><F id="t2" n="email" l="Email used for the order" type="email" required /><Btn>Track order</Btn></Form></aside></div></Page>;

const INVOICE = "body{font:15px/1.5 Mukta,sans-serif;color:#3A1A10;max-width:860px;margin:2rem auto;padding:0 1.2rem}h1{font:700 1.7rem 'Playfair Display',serif;color:#8B1A1A;margin:0}header,.two{display:flex;justify-content:space-between;gap:2rem;align-items:start;margin-bottom:1.5rem}table{width:100%;border-collapse:collapse}th{background:#FFF8EA;text-align:left}th,td{padding:.5rem;border-bottom:1px solid #EAD9B5}.r{text-align:right;white-space:nowrap}.t td{border:0;padding:.2rem .5rem}.t .g td{font-weight:700;font-size:1.15rem;border-top:2px solid #C9972B}button{background:#8B1A1A;color:#fff;border:0;border-radius:.5rem;padding:.6rem 1.2rem;font:700 1rem Mukta}@media print{button{display:none}body{margin:0}}";
function Invoice({ o, items, seller }) {
  const site = useSite(), tax = Number(o.tax), same = !seller.state || !o.state || o.state === seller.state, half = Math.round(tax * 50) / 100, incl = has(o.tax_included) ? ' (included)' : '';
  return <><style>{INVOICE}</style><header><img src={url('assets/img/logo.png')} width="170" alt="" /><div className="r"><h1>{seller.gstin ? 'Tax invoice' : 'Invoice'}</h1>No. {o.order_no}<br />{dt(o.paid_at || o.created_at)}</div></header>
    <div className="two"><div><strong>{site.site_name}</strong><br /><Nl t={site.address} /><br />{site.phone}{seller.gstin && <><br />GSTIN {seller.gstin}</>}</div><div><strong>Bill to</strong><br />{o.name}<br />{o.address && <><Nl t={o.address} /><br />{`${o.city}, ${o.state} ${o.pincode}`}<br /></>}{o.phone}{o.gst_number && <><br />GSTIN {o.gst_number}</>}</div></div>
    <table><thead><tr><th>Item</th><th>HSN</th>{['Price', 'Qty', 'Discount', 'GST', 'Total'].map(h => <th key={h} className="r">{h}</th>)}</tr></thead><tbody>{items.map((i, n) => <tr key={n}><td>{i.name}{i.variant_name && ` (${i.variant_name})`}</td><td>{i.hsn_code}</td><td className="r">{money(i.price)}</td><td className="r">{i.qty}</td><td className="r">{money(i.discount)}</td><td className="r">{Number(i.gst_rate)}%</td><td className="r">{money(i.total)}</td></tr>)}</tbody></table>
    <table className="t" style={{ maxWidth: 340, margin: '1rem 0 1rem auto' }}><tbody>{[['Items', o.subtotal], o.discount > 0 && ['Discount ' + (o.coupon_code || ''), o.discount, '-'], ['Shipping', o.shipping], ...(tax > 0 ? (same ? [['CGST' + incl, half], ['SGST' + incl, tax - half]] : [['IGST' + incl, tax]]) : [])].filter(Boolean).map(([k, v, s]) => <tr key={k}><td>{k}</td><td className="r">{s}{money(v)}</td></tr>)}<tr className="g"><td>Total</td><td className="r">{money(o.total)}</td></tr></tbody></table>
    <p>{seller.note}</p><button type="button" onClick={() => print()}>Print or save as PDF</button></>;
}

/* ---------- Text pages ---------- */

function About({ page }) {
  const s = useSite();
  return <Page><div className="founder mb-5"><div className="arch"><img src={img(s.founder_photo, 'assets/img/founder.webp')} alt={`${s.founder}, founder of ${s.site_name}`} /></div><div><h1>{page.title}</h1><blockquote>{s.founder_quote}</blockquote><p className="mb-0 fw-bold">{s.founder}, Founder</p><p className="muted">{s.founder_role}</p><a className="btn btn-primary" href={'tel:+91' + s.phone}>Call {s.phone}</a></div></div><Html h={page.html} /></Page>;
}
const TextPage = ({ page }) => <Page><h1>{page.title}</h1><p className="muted small">Last updated {dt(page.updated_at)}</p><Html h={page.html} /></Page>;
const Faq = ({ faqs }) => <Page><h1>Frequently asked questions</h1><div style={{ maxWidth: 820 }}>{faqs.map(f => <details key={f.question} className="box mb-2"><summary className="fw-bold">{f.question}</summary><p className="mt-2"><Nl t={f.answer} /></p></details>)}</div><p className="mt-4">Still have a question? <A href="contact">Write to us</A> or call <Phone />.</p></Page>;
const ErrorPage = ({ code, message }) => <Page><Empty><h1>{code === 404 ? 'Ye page nahi mila' : code === 403 ? 'You cannot open this page' : 'Please try again'}</h1><p>{message}</p><div className="btns justify-content-center"><A className="btn btn-primary" href="">Go to home page</A><A className="btn btn-line" href="shop">Shop</A></div></Empty></Page>;
function Contact() {
  const s = useSite(), wa = s.whatsapp || s.phone;
  return <Page><h1>Contact us</h1><div className="split"><div className="box"><h2>Write to us</h2><Form action="contact"><div className="visually-hidden" aria-hidden="true"><input name="website" tabIndex={-1} autoComplete="off" /></div>
    <div className="row g-3"><F col="col-md-6" id="c1" n="name" l="Name" req autoComplete="name" /><F col="col-md-6" id="c2" n="phone" l="Mobile number" inputMode="tel" autoComplete="tel" /><F col="col-12" id="c3" n="email" l="Email" type="email" req autoComplete="email" /><F col="col-12" id="c4" n="subject" l="Subject" /><F col="col-12" id="c5" n="message" l="Message" rows={5} req /></div><Btn className="btn-primary mt-3">Send message</Btn></Form></div>
    <aside className="box"><h2>Talk to us</h2><p><strong>Call</strong><br /><Phone /></p><p><strong>WhatsApp</strong><br /><a target="_blank" rel="noopener" href={waLink(wa, 'Namaste!')}>{wa}</a></p>{s.contact_email && <p><strong>Email</strong><br /><a href={'mailto:' + s.contact_email}>{s.contact_email}</a></p>}{s.address && <p><strong>Address</strong><br /><Nl t={s.address} /></p>}{s.hours && <p><strong>Hours</strong><br />{s.hours}</p>}</aside></div></Page>;
}

function Calendar() {
  const [td] = useState(P.today), [[y, m, sel], set] = useState(td), [live, setLive] = useState(false);
  useEffect(() => { setLive(true); }, []);
  const first = new Date(Date.UTC(y, m, 1)), go = n => { const d = new Date(Date.UTC(y, m + n, 1)); set([d.getUTCFullYear(), d.getUTCMonth(), 1]); };
  const name = o => first.toLocaleString('en-IN', { month: 'long', timeZone: 'UTC', ...o });
  return <Page><h1>Aaj ka Panchang aur Hindu calendar</h1><p className="muted">Lucknow ke liye. Kisi bhi tareekh par tap karein aur us din ka poora panchang dekhein. ○ Shukla paksha, ● Krishna paksha.</p>
    <div className="split"><div className="box"><div className="d-flex justify-content-between align-items-center mb-3"><button className="btn btn-line btn-sm" id="js-prev" type="button" onClick={() => go(-1)}>Pichhla</button><h2 className="m-0" id="js-cal-title">{live && name({ year: 'numeric' })}</h2><button className="btn btn-line btn-sm" id="js-next" type="button" onClick={() => go(1)}>Agla</button></div>
      <div className="cal" id="js-cal">{['Ravi', 'Som', 'Mangal', 'Budh', 'Guru', 'Shukra', 'Shani'].map(x => <div key={x} className="dow">{x}</div>)}{Array.from({ length: first.getUTCDay() }, (_, i) => <div key={'b' + i} />)}{live && Array.from({ length: new Date(Date.UTC(y, m + 1, 0)).getUTCDate() }, (_, i) => { const k = i + 1, x = P.day(y, m, k); return <button key={k} type="button" aria-pressed={k === sel} className={[x.tithiIndex === 14 && 'pur', x.tithiIndex === 29 && 'ama', y === td[0] && m === td[1] && k === td[2] && 'now', k === sel && 'sel'].filter(Boolean).join(' ')} onClick={() => set([y, m, k])}><b>{k} {x.paksha === 'Shukla' ? '○' : '●'}</b>{x.tithi}</button>; })}</div></div>
      <aside><div className="box" id="js-cal-day" aria-live="polite">{live && <><h2>{sel} {name()}</h2><PanchangRows x={P.day(y, m, sel)} /></>}</div></aside></div>
    <p className="small muted mt-3">Samay ki ganana ki gayi hai aur chhape hue panchang se kuch minute alag ho sakti hai. Muhurat ke liye Pandit Ji se salah lein.</p></Page>;
}

/* ---------- Pandit Ji ---------- */

const PanditHome = ({ cats, services, pandits }) => <Page>
  <div className="band mb-5"><div><h1 className="display" style={{ color: 'var(--jyoti)' }}>Pandit Ji, aapke ghar par</h1><p className="fs-5">Pooja chunein, Pandit Ji chunein, aur apni suvidha ka samay tay karein. Charges are shown before you pay.</p><div className="btns"><A className="btn btn-gold" href="book-pandit">Book a Pandit</A><A className="btn btn-ghost" href="find-pandit">Find a Pandit</A></div></div><div className="arch"><img src={img(PANDIT_IMG)} alt="" /></div></div>
  <h2>Which pooja do you need?</h2><div className="chips mt-3">{cats.map(c => <A key={c.id} className="chip" href={'book-pandit?category=' + c.id}>{c.name}</A>)}</div>
  {services.length > 0 && <><h2 className="mt-5 mb-3" id="popular">Popular poojas</h2><ServiceGrid rows={services} /></>}
  {pandits.length > 0 && <><div className="sec-head mt-5"><h2>Our Pandits</h2><A href="find-pandit">View all</A></div><PanditGrid rows={pandits} /></>}
  <h2 className="mt-5">How booking works</h2><ol className="fs-5"><li>Choose the pooja and see which Pandits offer it.</li><li>Pick a date and a free time, then add the address.</li><li>Pay online. Pandit Ji accepts, and you get a confirmation.</li></ol>
  <div className="box mt-4"><h2>Aap Pandit Ji hain?</h2><p>Register, set your own charges and timings, and receive bookings near you.</p><A className="btn btn-primary" href="pandit/register">Become a Pandit partner</A></div></Page>;

function FindPandit({ services, tree, list }) {
  const q = useQuery(), { phone } = useSite();
  return <Page><h1>Find a Pandit</h1><Form method="get" className="filters"><F raw col="" id="f1" n="service" l="Pooja" v={q('service')} options={[['', 'Any pooja'], ...services.map(s => [s.id, s.name])]} /><F raw col="" id="f2" n="category" l="Speciality" v={q('category')} options={[['', 'Any'], ...treeOptions(tree)]} /><F raw col="" id="f3" n="city" l="City or PIN code" v={q('city')} /><F raw col="" id="f4" n="language" l="Language" v={q('language')} /><Btn>Search</Btn></Form>
    <p className="muted" aria-live="polite">{list.total} found</p>{list.rows.length > 0 ? <><div className="mb-4"><PanditGrid rows={list.rows} /></div><Pager list={list} /></> : <Empty><p>No Pandit Ji matches this search yet. Try a nearby city, or call {phone} and we will help you.</p></Empty>}</Page>;
}

const PanditProfile = ({ p, services, cats, days, reviews }) => <Page><div className="founder"><div className="arch"><img src={img(p.photo, PANDIT_IMG)} alt={p.name} /></div><div>
  {has(p.is_demo) && <p><span className="demo">Demo profile</span> <span className="small">This sample shows how a profile looks. It is not a real person.</span></p>}
  <h1>{p.name}</h1><p className="fs-5 mb-1">{p.specialization}</p>{has(p.rating_count) && <p><Stars r={p.rating_avg} /> {Number(p.rating_avg).toFixed(1)} from {p.rating_count} bookings</p>}
  <table className="spec mb-3" style={{ maxWidth: 560 }}><tbody>{[['Experience', p.experience_years + ' years'], ['City', [p.city, p.state].filter(Boolean).join(', ')], ['Service areas', p.service_areas], ['Languages', p.languages], ['Training', p.qualification]].filter(r => r[1]).map(([k, v]) => <tr key={k}><th scope="row">{k}</th><td>{v}</td></tr>)}</tbody></table>
  <A className="btn btn-primary btn-lg" href={'book-pandit?pandit=' + p.id}>Book {p.name}</A></div></div>
  <div className="split mt-5"><div>{p.bio && <><h2>About</h2><p className="prose"><Nl t={p.bio} /></p></>}
    <h2 className="mt-4">Pooja services and charges</h2>{services.map(s => <div key={s.id} className="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom py-3"><div><A href={'pooja-services/' + s.slug}><strong>{s.name}</strong></A><div className="small muted">About {hours(s.duration_minutes)} hours</div></div><div className="d-flex align-items-center gap-3"><span className="price">{money(s.price)}</span><A className="btn btn-line btn-sm" href={`book-pandit?pandit=${p.id}&service=${s.id}`}>Book</A></div></div>)}{!services.length && <p className="muted">Services will be listed soon.</p>}
    <h2 className="mt-5">Reviews</h2><Reviews rows={reviews} /></div>
  <aside><div className="box mb-3"><h2>Weekly timings</h2><table className="spec"><tbody>{days.map((d, i) => <tr key={i}><th>{DAYS[d.weekday]}</th><td>{dt(d.start_time, 'g:i A')} to {dt(d.end_time, 'g:i A')}</td></tr>)}</tbody></table></div>{cats.length > 0 && <div className="box"><h2>Specialities</h2><p>{cats.join(', ')}</p></div>}</aside></div></Page>;

const Services = ({ cats, services }) => <Page><h1>Pooja services</h1><p className="muted">The final charge depends on the Pandit Ji you choose.</p>{cats.map(c => { const l = services.filter(s => s.category_id === c.id); return l.length > 0 && <div key={c.id}><h2 className="mt-4 mb-3">{c.name}</h2><ServiceGrid rows={l} /></div>; })}</Page>;
const Needed = ({ list }) => <><h2>Samagri needed</h2><ul className="mb-0">{list.map(x => <li key={x}>{x}</li>)}</ul></>;

function ServicePage({ s, products, pandits }) {
  const { phone } = useSite();
  return <Page><div className="founder"><div className="arch"><img src={img(s.image, HAVAN_IMG)} alt="" /></div><div><h1>{s.name}</h1><p className="price fs-3">From {money(s.starting_price)}</p><p>About {hours(s.duration_minutes)} hours, {{ at_home: 'at your home', online: 'online', temple: 'at a temple' }[s.service_type]}</p><A className="btn btn-primary btn-lg" href={'book-pandit?service=' + s.id}>Choose Pandit Ji and date</A></div></div>
    <div className="split mt-5"><Html h={s.html} />{s.samagri.length > 0 && <aside className="box"><Needed list={s.samagri} /></aside>}</div>
    {products.length > 0 && <><h2 className="mt-5 mb-3">Samagri from our shop</h2><Samagri products={products} /></>}
    {pandits.length > 0 ? <><h2 className="mt-5 mb-3">Pandits for this pooja</h2><PanditGrid rows={pandits} /></> : <div className="empty mt-5"><p>Pandits for this pooja will be listed soon. Call {phone} and we will arrange one.</p></div>}</Page>;
}

const Steps = ({ at }) => <ol className="steps">{['Choose pooja', 'Choose Pandit Ji', 'Date and details', 'Payment'].map((t, i) => <li key={t} className={i < at ? 'ok' : i === at ? 'on' : undefined}>{t}</li>)}</ol>;
function Book({ cats, cat, services, service, pandits, pan }) {
  const { phone } = useSite();
  return <Page><h1>Book a Pandit</h1><Steps at={service ? 1 : 0} />
    {!service ? <>{!pan && <nav className="chips" aria-label="Pooja category"><A className={'chip' + (cat ? '' : ' on')} href="book-pandit">All</A>{cats.map(c => <A key={c.id} className={'chip' + (cat === Number(c.id) ? ' on' : '')} href={'book-pandit?category=' + c.id}>{c.name}</A>)}</nav>}
      {services.length > 0 ? <div className="svc-grid">{services.map(s => <A key={s.id} className="svc" href={'book-pandit?' + qs({ service: s.id, pandit: pan || '' })}><img src={img(s.image, HAVAN_IMG)} alt="" loading="lazy" /><span><b>{s.name}</b><span className="small muted">About {hours(s.duration_minutes)} hours</span><br />{pan ? '' : 'From '}{money(s.starting_price)}</span></A>)}</div> : <Empty><p>No pooja is listed here yet. Call {phone} and we will arrange it.</p></Empty>}</>
      : <><p className="fs-5">Pandits for <strong>{service.name}</strong>. <A href="book-pandit">Change pooja</A></p>{pandits.length > 0 ? <PanditGrid rows={pandits} service={service} /> : <Empty><p>No Pandit Ji is listed for this pooja yet. Call {phone} and we will arrange one.</p></Empty>}</>}</Page>;
}

const SAMAGRI = { pandit: 'Pandit Ji brings the samagri', customer: 'I will arrange the samagri', shop: 'I will buy the samagri from this shop' };
function BookDetails({ p, s, addresses, products, blocked, u, form_key, min, max, hold }) {
  const old = useOld(), home = s.service_type !== 'online', opts = Object.keys(SAMAGRI).filter(k => has(s[`opt_${k}_samagri`])), slot = { pandit: p.id, service: s.id, min, max };
  return <Page><h1>{s.name}</h1><Steps at={2} />{blocked && <div className="alert alert-info">{blocked}</div>}
    <div className="split"><div className="box">{!u ? <><label className="form-label" htmlFor="js-date">Check free times</label><Slots {...slot} /><p>Please log in or create an account to finish your booking.</p><div className="btns"><A className="btn btn-primary" href="login">Log in</A><A className="btn btn-line" href="register">Create account</A></div></>
      : <Form action="book-pandit"><Hidden n="key" v={form_key} /><Hidden n="pandit" v={p.id} /><Hidden n="service" v={s.id} />
        <fieldset><legend>Date and time</legend><label className="form-label req" htmlFor="js-date">Date</label><Slots {...slot} name="date" required idle="Choose a date to see free times." /></fieldset>
        <fieldset><legend>Samagri</legend>{opts.map((k, i) => <Check key={k} type="radio" id={'sm' + k} n="samagri" v={k} req l={SAMAGRI[k]} on={old('samagri') ? old('samagri') === k : !i} />)}</fieldset>
        <fieldset><legend>Your details</legend>{addresses.length > 0 && home && <AddressPicker list={addresses} blank />}
          <div className="row g-3"><F col="col-md-6" id="b1" n="name" l="Name" req v={u.name} /><F col="col-md-6" id="b2" n="phone" l="Mobile number" req inputMode="tel" v={u.phone} /><F col="col-12" id="b3" n="email" l="Email" type="email" req v={u.email} />{home && <AddressFields a={addresses[0]} ids="ba" lab="Ceremony address" />}<F col="col-12" id="b8" n="instructions" l="Special instructions" rows={3} placeholder="Gotra, number of family members, landmark…" /></div></fieldset>
        <Check col="form-check mb-3" id="ag" n="agree" req l={<>I accept the <Ext href="page/terms-conditions">terms</Ext> and <Ext href="page/refund-cancellation-policy">cancellation policy</Ext>.</>} /><Btn className="btn-cta btn-lg" disabled={!!blocked}>Continue to payment</Btn></Form>}</div>
      <aside className="box"><div className="d-flex gap-3 align-items-center mb-3"><img src={img(p.photo, PANDIT_IMG)} alt="" width="70" height="78" style={{ objectFit: 'cover', borderRadius: 'var(--arch)', border: '2px solid var(--gold)' }} /><div><strong>{p.name}</strong>{has(p.is_demo) && <> <span className="demo">Demo</span></>}<br /><span className="muted">{p.city}</span></div></div><table className="sum"><tbody><tr><td>{s.name}</td><td>{money(s.price)}</td></tr><tr><td>Duration</td><td>About {hours(s.duration_minutes)} hours</td></tr><tr className="tot"><td>To pay</td><td>{money(s.price)}</td></tr></tbody></table><p className="small muted mt-3">Your slot is held for {hold} minutes while you pay.</p>{s.samagri.length > 0 && <Needed list={s.samagri} />}</aside></div>
    {products.length > 0 && <><h2 className="mt-5 mb-3">Recommended samagri</h2><Samagri products={products} /></>}</Page>;
}

/* ---------- Login and registration ---------- */

const AuthBox = ({ title, children }) => <div className="container"><div className="auth box"><h1>{title}</h1>{children}</div></div>;
const Agree = ({ text }) => <Check col="form-check my-3" id="ag" n="agree" req l={<>{text} <Ext href="page/terms-conditions">terms</Ext> and <Ext href="page/privacy-policy">privacy policy</Ext>.</>} />;
const Login = ({ role }) => <AuthBox title={{ admin: 'Admin login', pandit: 'Pandit Ji login' }[role] || 'Log in'}><Form><F id="l1" n="email" l="Email" type="email" required autoComplete="username" /><F id="l2" n="password" l="Password" type="password" required autoComplete="current-password" /><Btn className="btn-primary btn-lg w-100">Log in</Btn></Form><p className="mt-3 mb-1"><A href="forgot-password">Forgot your password?</A></p>
  {role === 'customer' && <><p className="mb-1">New here? <A href="register"><strong>Create an account</strong></A></p><p className="mb-0 small muted">Are you a Pandit Ji? <A href="pandit/login">Log in here</A></p></>}
  {role === 'pandit' && <><p className="mb-1">Not registered yet? <A href="pandit/register"><strong>Become a Pandit partner</strong></A></p><p className="mb-0 small muted">Customer? <A href="login">Log in here</A></p></>}</AuthBox>;
const Register = () => <AuthBox title="Create your account"><p className="muted">One account for shopping, downloads and Pandit bookings.</p><Form><F id="r1" n="name" l="Full name" req autoComplete="name" /><F id="r2" n="phone" l="Mobile number" req inputMode="tel" autoComplete="tel" /><F id="r3" n="email" l="Email" type="email" req autoComplete="email" /><NewPassword /><Agree text="I accept the" /><Btn className="btn-primary btn-lg w-100">Create account</Btn></Form><p className="mt-3 mb-0">Already registered? <A href="login">Log in</A></p></AuthBox>;
const Forgot = () => <AuthBox title="Forgot password"><p className="muted">Enter your email and we will send a link to choose a new one.</p><Form><F id="f1" n="email" l="Email" type="email" required autoComplete="email" /><Btn>Send reset link</Btn></Form></AuthBox>;
const Reset = ({ r, token }) => <AuthBox title="Choose a password"><p className="muted">For {r.name}</p><Form action={'reset-password/' + token}><NewPassword l="New password" /><Btn className="btn-primary mt-3">Save password</Btn></Form></AuthBox>;
const RegisterPandit = ({ cats, services }) => <div className="container"><div className="auth wide"><h1>Become a Pandit partner</h1><p className="muted">Fill in your details. Our team checks every application before the profile goes live.</p><Form className="box" encType="multipart/form-data">
  <fieldset><legend>Your account</legend><div className="row g-3 mb-3"><F col="col-md-6" id="p1" n="name" l="Full name" req autoComplete="name" /><F col="col-md-6" id="p2" n="phone" l="Mobile number" req inputMode="tel" autoComplete="tel" /><F col="col-12" id="p3" n="email" l="Email" type="email" req autoComplete="email" /></div><NewPassword /></fieldset>
  <fieldset><legend>Profile</legend><F id="ph" n="photo" l="Profile photo" type="file" accept="image/*" req /><PanditFields p={{}} /></fieldset>
  <fieldset><legend>Pooja categories</legend><PanditCats cats={cats} mine={[]} /></fieldset>
  <fieldset><legend>Services and charges</legend><p className="muted">Enter your charge for each pooja you offer. Leave the others empty.</p><PanditPrices services={services} /></fieldset>
  <fieldset><legend>Weekly timings</legend><AvailabilityTable avail={{}} /></fieldset>
  <fieldset><legend>Verification</legend><div className="row g-3"><F raw col="col-md-5" id="dt" n="doc_type" l="Document type" req options={['Aadhaar card', 'PAN card', 'Voter ID', 'Training certificate', 'Other']} /><F col="col-md-7" id="dc" n="documents[]" l="Documents (PDF, JPG or PNG)" type="file" accept=".pdf,image/jpeg,image/png" multiple req /></div><p className="form-text">Only our team can see these. They are never shown on your profile.</p></fieldset>
  <Agree text="My details are correct and I accept the" /><Btn className="btn-primary btn-lg">Send application</Btn></Form></div></div>;

export default {
  'site/home': Home, 'site/shop': Shop, 'site/categories': Categories, 'site/product': Product, 'site/build-kit': BuildKit, 'site/cart': Cart, 'site/checkout': Checkout, 'site/pay': Pay, 'site/pay-now': PayNow, 'site/pay-wait': PayWait, 'site/track': Track, 'site/invoice': Invoice,
  'site/about': About, 'site/page': TextPage, 'site/faq': Faq, 'site/error': ErrorPage, 'site/contact': Contact, 'site/panchang': Calendar,
  'site/pandit-ji': PanditHome, 'site/find-pandit': FindPandit, 'site/pandit': PanditProfile, 'site/services': Services, 'site/service': ServicePage, 'site/book': Book, 'site/book-details': BookDetails,
  'auth/login': Login, 'auth/register': Register, 'auth/forgot': Forgot, 'auth/reset': Reset, 'auth/register-pandit': RegisterPandit,
};
