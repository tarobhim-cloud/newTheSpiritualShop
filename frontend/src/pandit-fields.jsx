// Form parts used by pandit registration, the pandit's own profile and the admin's pandit form.
import { Check, F, money, stateOptions, useOld } from './core.jsx';

export const DOC_TYPES = ['Aadhaar card', 'PAN card', 'Voter ID', 'Training certificate', 'Other'];

export const PanditFields = ({ p }) => <div className="row g-3">
  <F col="col-md-6" id="q1" n="whatsapp" l="WhatsApp number" inputMode="tel" v={p.whatsapp} /><F col="col-md-6" id="q2" n="experience_years" l="Years of experience" type="number" min="0" max="80" req v={p.experience_years} />
  <F col="col-12" id="q3" n="address" l="Address" rows={2} req v={p.address} /><F col="col-md-4" id="q4" n="city" l="City" req v={p.city} /><F col="col-md-5" id="q5" n="state" l="State" req v={p.state} options={stateOptions} /><F col="col-md-3" id="q6" n="pincode" l="PIN code" req inputMode="numeric" maxLength={6} v={p.pincode} />
  <F col="col-md-6" id="q7" n="languages" l="Languages" req placeholder="Hindi, Sanskrit" v={p.languages} /><F col="col-md-6" id="q8" n="specialization" l="Specialization" maxLength={255} v={p.specialization} /><F col="col-md-6" id="q9" n="qualification" l="Qualification or training" maxLength={255} v={p.qualification} /><F col="col-md-6" id="q10" n="service_areas" l="Areas you travel to" maxLength={400} v={p.service_areas} />
  <F col="col-12" id="q11" n="bio" l="About you" rows={4} maxLength={3000} v={p.bio} /></div>;

export function PanditCats({ cats, mine }) {
  const old = useOld(), on = (old.all.categories ? Object.values(old.all.categories) : mine).map(String);
  return <div className="row">{cats.map(c => <div key={c.id} className="col-sm-6 col-lg-4"><Check id={'pc' + c.id} n="categories[]" v={c.id} l={c.name} on={on.includes(String(c.id))} /></div>)}</div>;
}

export function PanditPrices({ services }) {
  const old = useOld();
  return <div className="row g-2">{services.map(s => { const v = old.all.services?.[s.id] ?? s.price ?? ''; return <div key={s.id} className="col-md-6"><div className="d-flex align-items-center gap-2"><label className="flex-grow-1" htmlFor={'sv' + s.id}>{s.name} <span className="small muted">(from {money(s.starting_price)})</span></label><input className="form-control" style={{ width: 125 }} id={'sv' + s.id} name={`services[${s.id}]`} inputMode="decimal" placeholder="₹" defaultValue={v === '' || isNaN(v) ? v : Number(v)} /></div></div>; })}</div>;
}

const WEEK = [[1, 'Monday'], [2, 'Tuesday'], [3, 'Wednesday'], [4, 'Thursday'], [5, 'Friday'], [6, 'Saturday'], [0, 'Sunday']];
/** Up to two shifts a day. `avail` is { weekday: [[from, to], …] }; a new pandit starts with every day from 6 to 6. */
export function AvailabilityTable({ avail }) {
  const old = useOld().all.avail, any = Object.keys(avail).length > 0;
  return <div className="tbl"><table className="avgrid"><thead><tr><th>Day</th><th>From</th><th>To</th><th>Second shift from</th><th>To</th></tr></thead><tbody>{WEEK.map(([d, name]) => {
    const r = avail[d] || [], on = old ? !!old[d]?.on : any ? r.length > 0 : true;
    return <tr key={d}><td><Check id={'av' + d} n={`avail[${d}][on]`} l={name} on={on} /></td>{[['from', 0, 0, '06:00'], ['to', 0, 1, '18:00'], ['from2', 1, 0, ''], ['to2', 1, 1, '']].map(([k, i, j, def]) => <td key={k}><input className="form-control" type="time" name={`avail[${d}][${k}]`} defaultValue={old?.[d]?.[k] ?? r[i]?.[j] ?? (i || any ? '' : def)} aria-label={`${name} ${k}`} /></td>)}</tr>;
  })}</tbody></table></div>;
}

export const PayoutFields = ({ p }) => <div className="row g-3">
  <F col="col-md-6" id="y1" n="pay_holder" l="Account holder" v={p.holder} /><F col="col-md-6" id="y2" n="pay_bank" l="Bank name" v={p.bank} />
  <F col="col-md-5" id="y3" n="pay_account" l="Account number" inputMode="numeric" autoComplete="off" placeholder={p.account_end ? `Saved, ending ${p.account_end}. Type to change` : ''} /><F col="col-md-3" id="y4" n="pay_ifsc" l="IFSC code" maxLength={11} v={p.ifsc} /><F col="col-md-4" id="y5" n="pay_upi" l="UPI ID" v={p.upi} /></div>;
