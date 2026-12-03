import React from 'react';
import ReactDOM from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import App from './App';
import { AuthProvider } from './auth';
import { ToastProvider } from './components/ui';
import './styles.css';

// On phones, tables with class "stack" show each cell with its column name (set here from the header row).
new MutationObserver(() => {
  for (const cell of document.querySelectorAll('table.stack td:not([data-l])')) {
    const head = cell.closest('table').querySelector('thead tr');
    cell.dataset.l = head?.cells[cell.cellIndex]?.textContent || '';
  }
}).observe(document.documentElement, { childList: true, subtree: true });

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <BrowserRouter>
      <AuthProvider>
        <ToastProvider>
          <App />
        </ToastProvider>
      </AuthProvider>
    </BrowserRouter>
  </React.StrictMode>,
);
