import { iniciarAvisoSessao } from './modules/sessao.js';
import { iniciarCargos } from './modules/cargos.js';
import { iniciarSenhaProvisoria } from './modules/senha-provisoria.js';
import { iniciarCadastroInsumos } from './modules/cadastro-insumos.js';
iniciarCadastroInsumos();
iniciarSenhaProvisoria();
iniciarCargos();
iniciarAvisoSessao();
const body = document.body;
const sidebar = document.querySelector('#sidebar');
const toggles = [...document.querySelectorAll('[data-sidebar-toggle]')];
const mobile = matchMedia('(max-width: 800px)');
let previousFocus;
function syncSidebar() {
  const expanded = mobile.matches ? body.classList.contains('nav-open') : !body.classList.contains('nav-collapsed');
  toggles.forEach(button => button.setAttribute('aria-expanded', String(expanded)));
  if (sidebar) sidebar.inert = mobile.matches && !expanded;
}
function closeSidebar() {
  body.classList.remove('nav-open');
  syncSidebar();
  previousFocus?.focus();
}
toggles.forEach(button => button.addEventListener('click', () => {
  if (mobile.matches) {
    previousFocus = button;
    body.classList.toggle('nav-open');
    syncSidebar();
    if (body.classList.contains('nav-open')) sidebar?.querySelector('a')?.focus();
  } else {
    body.classList.toggle('nav-collapsed');
    syncSidebar();
  }
}));
document.querySelectorAll('[data-sidebar-close]').forEach(button => button.addEventListener('click', closeSidebar));
mobile.addEventListener('change', () => {
  body.classList.remove('nav-open', 'nav-collapsed');
  syncSidebar();
});
syncSidebar();
document.addEventListener('keydown', event => {
  if (event.key === 'Escape') {
    if (body.classList.contains('nav-open')) closeSidebar();
    document.querySelectorAll('.user-menu[open]').forEach(menu => { menu.open = false; menu.querySelector('summary').focus(); });
  }
  if (event.key === 'Tab' && mobile.matches && body.classList.contains('nav-open') && sidebar) {
    const links = [...sidebar.querySelectorAll('a, button')];
    if (event.shiftKey && document.activeElement === links[0]) { links.at(-1).focus(); event.preventDefault(); }
    if (!event.shiftKey && document.activeElement === links.at(-1)) { links[0].focus(); event.preventDefault(); }
  }
});
document.addEventListener('click', event => {
  document.querySelectorAll('.user-menu[open]').forEach(menu => { if (!menu.contains(event.target)) menu.open = false; });
});
document.querySelectorAll('[data-password-toggle]').forEach(button => button.addEventListener('click', () => {
  const field = document.getElementById(button.dataset.passwordToggle);
  const showing = field.type === 'password';
  field.type = showing ? 'text' : 'password';
  button.setAttribute('aria-pressed', String(showing));
  button.setAttribute('aria-label', showing ? 'Ocultar senha' : 'Mostrar senha');
}));
document.querySelectorAll('[data-open-dialog]').forEach(button => button.addEventListener('click', () => document.getElementById(button.dataset.openDialog)?.showModal()));
document.querySelectorAll('[data-loading-form]').forEach(form => form.addEventListener('submit', () => {
  const button = form.querySelector('[type="submit"]');
  button.disabled = true;
  button.classList.add('is-loading');
  button.setAttribute('aria-busy', 'true');
}));
addEventListener('pageshow', () => document.querySelectorAll('.is-loading').forEach(button => {
  button.disabled = false;
  button.classList.remove('is-loading');
  button.removeAttribute('aria-busy');
}));
