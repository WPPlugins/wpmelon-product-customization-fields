import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App } from './App';
import { proRegistry } from '@/utils/pro-registry';
import './styles/main.css';

// Pro's bundle (a later module script) fills the registry after this runs.
window.__wpmPcfProRegistry = proRegistry;

const root = document.getElementById('wpm-pcf-root');
if (root) {
  createRoot(root).render(
    <StrictMode>
      <App />
    </StrictMode>
  );
}
