import React, { lazy, Suspense } from 'react';
import { createRoot } from 'react-dom/client';
import './styles.css';
import './navegacion.css';
import './kardex.css';
import './tesoreria.css';
import './conciliacion-bancaria.css';
import './accessibility.css';
import './reportes.css';
import './configuracion.css';
import './modal-system.css';
import './tema-dashboard.css';
import './sunat-beta.css';
import './consulta-documento.css';
import './design-system.css';

const App = lazy(() => import('./App.jsx'));
const PlataformaApp = lazy(() => import('./PlataformaApp.jsx'));
const rutaActual = window.location.pathname;
const esRutaPlataforma = rutaActual === '/plataforma' || rutaActual.startsWith('/plataforma/');
const Aplicacion = esRutaPlataforma ? PlataformaApp : App;

createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <Suspense fallback={<main className="loading-screen" role="status" aria-live="polite">Cargando CAMDIX ERP…</main>}>
      <Aplicacion />
    </Suspense>
  </React.StrictMode>,
);
