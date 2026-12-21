import { createRoot } from 'react-dom/client';
import { App, loadPages } from './app.jsx';

const first = JSON.parse(document.getElementById('page').textContent);
loadPages(first.page).then(() => createRoot(document.getElementById('app')).render(<App first={first} />));