// Client API partagé ConnectCom (Front-end -> Backend PHP 8)
(function (global) {
  function resolveApiBase() {
    if (global.CONNECTCOM_API_BASE) {
      return global.CONNECTCOM_API_BASE.replace(/\/+$/, '');
    }
    if (global.location && (global.location.protocol === 'http:' || global.location.protocol === 'https:')) {
      return '../backend';
    }
    return 'http://localhost/projet8G15/backend';
  }

  const API_BASE = resolveApiBase();
  let csrfToken = null;

  async function ensureCsrfToken() {
    if (csrfToken) return csrfToken;
    const res = await fetch(`${API_BASE}/auth/csrf.php`, {
      method: 'GET',
      credentials: 'include',
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.csrf_token) {
      throw new Error(data.error || 'Impossible de récupérer le jeton de sécurité CSRF.');
    }
    csrfToken = data.csrf_token;
    return csrfToken;
  }

  async function apiRequest(path, { method = 'GET', body = null } = {}) {
    if (global.location && global.location.protocol === 'file:') {
      throw new Error(
        'Ouvrez le site via Apache/XAMPP (ex. http://localhost/projet8G15/front-end/Acceuil.html) et non directement en fichier local (file://).'
      );
    }

    const upperMethod = method.toUpperCase();
    const headers = {};
    const options = {
      method: upperMethod,
      credentials: 'include',
      headers,
    };

    if (upperMethod !== 'GET' && upperMethod !== 'HEAD') {
      headers['X-CSRF-Token'] = await ensureCsrfToken();
    }

    if (body instanceof FormData) {
      options.body = body;
    } else if (body !== null) {
      headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }

    const res = await fetch(`${API_BASE}${path}`, options);
    const data = await res.json().catch(() => ({}));

    if (data && data.csrf_token) {
      csrfToken = data.csrf_token;
    }

    if (!res.ok) {
      const err = new Error(data.error || `Erreur serveur (${res.status})`);
      err.status = res.status;
      throw err;
    }

    return data;
  }

  async function logoutAndRedirect(redirectUrl = 'connexion.html') {
    try {
      await apiRequest('/auth/logout.php', { method: 'POST' });
    } catch (e) {
      // Ignore si déjà déconnecté
    }
    csrfToken = null;
    if (redirectUrl) {
      global.location.href = redirectUrl;
    } else {
      global.location.reload();
    }
  }

  async function syncPublicHeaderAuth(containerId, ctaConfigs = []) {
    if (global.location && global.location.protocol === 'file:') return null;
    const container = document.getElementById(containerId);
    if (!container) return null;

    try {
      const data = await apiRequest('/auth/me.php?optional=1');
      if (!data || !data.authenticated || !data.user) {
        return null;
      }

      const user = data.user;
      const isAdmin = user.role === 'admin';
      const dashboardUrl = isAdmin ? 'admin-tableau-de-bord.html' : 'tableau-de-bord-utilisateur.html';
      const spaceLabel = isAdmin ? 'Administration' : 'Mon espace';
      const fullName = [user.prenom, user.nom].filter(Boolean).join(' ').trim() || user.email;
      const initials = ((user.prenom?.[0] || '') + (user.nom?.[0] || '')).toUpperCase() || 'CC';

      container.textContent = '';

      const spaceLink = document.createElement('a');
      spaceLink.href = dashboardUrl;
      spaceLink.title = 'Accéder à ' + spaceLabel;
      spaceLink.className = 'inline-flex items-center gap-2 whitespace-nowrap font-label-md text-label-md text-on-primary bg-primary-container hover:bg-primary px-3.5 py-2 rounded transition-all shadow-sm';

      const badge = document.createElement('span');
      badge.className = 'w-6 h-6 rounded-full bg-white/20 text-white text-[11px] font-bold inline-flex items-center justify-center shrink-0';
      badge.textContent = initials;

      const labelWrap = document.createElement('span');
      labelWrap.className = 'hidden sm:inline';
      labelWrap.textContent = fullName + ' • ' + spaceLabel;

      const mobileLabel = document.createElement('span');
      mobileLabel.className = 'sm:hidden';
      mobileLabel.textContent = spaceLabel;

      spaceLink.appendChild(badge);
      spaceLink.appendChild(labelWrap);
      spaceLink.appendChild(mobileLabel);

      const logoutBtn = document.createElement('button');
      logoutBtn.type = 'button';
      logoutBtn.title = 'Se déconnecter';
      logoutBtn.className = 'inline-flex items-center gap-1.5 whitespace-nowrap font-label-md text-label-md text-red-700 bg-red-50 hover:bg-red-100 px-3 py-2 rounded transition-colors';

      const logoutIcon = document.createElement('span');
      logoutIcon.className = 'material-symbols-outlined text-[18px]';
      logoutIcon.textContent = 'logout';

      const logoutText = document.createElement('span');
      logoutText.className = 'hidden md:inline';
      logoutText.textContent = 'Déconnexion';

      logoutBtn.appendChild(logoutIcon);
      logoutBtn.appendChild(logoutText);
      logoutBtn.addEventListener('click', () => logoutAndRedirect(''));

      container.appendChild(spaceLink);
      container.appendChild(logoutBtn);

      ctaConfigs.forEach((cfg) => {
        const el = document.getElementById(cfg.id);
        if (!el) return;
        el.href = dashboardUrl;
        const iconEl = el.querySelector('.material-symbols-outlined');
        el.textContent = '';
        if (iconEl) {
          iconEl.textContent = 'dashboard';
          el.appendChild(iconEl);
        }
        el.appendChild(document.createTextNode(isAdmin ? cfg.adminText : cfg.userText));
      });

      return user;
    } catch (e) {
      return null;
    }
  }

  global.ConnectComAPI = {
    API_BASE,
    apiRequest,
    ensureCsrfToken,
    logoutAndRedirect,
    syncPublicHeaderAuth,
  };
})(window);
