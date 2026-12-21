// Draws a page as plain HTML from its data. Used only by the automatic tests.
import { renderToStaticMarkup } from 'react-dom/server';
import { Ctx, setBase } from './core.jsx';
import SiteLayout from './layout-site.jsx';
import PanelLayout from './layout-panel.jsx';
import shop from './pages/shop.jsx';
import account from './pages/account.jsx';
import admin from './pages/admin.jsx';

const pages = { ...shop, ...account, ...admin }, no = () => {};
export function render(data) {
  setBase(data.shared.base);
  const Page = pages[data.page], Layout = data.area === 'bare' ? ({ children }) => children : data.area === 'site' ? SiteLayout : PanelLayout;
  return renderToStaticMarkup(<Ctx.Provider value={{ data, visit: no, toast: no, setCart: no, visitKey: 0 }}><Layout><Page {...data.props} /></Layout></Ctx.Provider>);
}