/**
 * EduSync Global Application Scripts
 * Mobile navigation, UI helpers, and API communication layer
 */

window.EduSync = {
    // API Request Wrapper
    api: async function(url, method = 'GET', data = null) {
        const options = {
            method: method,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        };

        if (data !== null) {
            if (data instanceof FormData) {
                options.body = data;
            } else {
                options.headers['Content-Type'] = 'application/json';
                options.body = JSON.stringify(data);
            }
        }

        try {
            const response = await fetch(url, options);
            const contentType = response.headers.get('content-type') || '';
            
            if (contentType.includes('application/json')) {
                const json = await response.json();
                if (!response.ok && !json.message) {
                    json.message = `HTTP Error ${response.status}`;
                }
                return json;
            } else {
                const text = await response.text();
                return {
                    success: response.ok,
                    message: response.ok ? 'Success' : `Server responded with ${response.status}`,
                    data: text
                };
            }
        } catch (error) {
            console.error('API Error:', error);
            return {
                success: false,
                message: error.message || 'Network communication error'
            };
        }
    },

    // Modern Toast Notification
    toast: function(message, type = 'info') {
        let container = document.getElementById('edusync-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'edusync-toast-container';
            container.style.cssText = 'position:fixed; top:20px; right:20px; z-index:9999; display:flex; flex-direction:column; gap:10px; max-width:380px; width:calc(100% - 40px); pointer-events:none;';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.style.cssText = 'pointer-events:auto; padding:14px 18px; border-radius:10px; font-weight:500; font-size:0.9rem; box-shadow:0 10px 25px -5px rgba(0,0,0,0.2); display:flex; align-items:center; justify-content:space-between; gap:12px; transition:all 0.3s cubic-bezier(0.16, 1, 0.3, 1); transform:translateY(-10px); opacity:0;';

        let bg = '#1e293b', fg = '#ffffff', icon = 'bi-info-circle';
        if (type === 'success') { bg = '#059669'; fg = '#ffffff'; icon = 'bi-check-circle-fill'; }
        else if (type === 'danger' || type === 'error') { bg = '#dc2626'; fg = '#ffffff'; icon = 'bi-exclamation-triangle-fill'; }
        else if (type === 'warning') { bg = '#d97706'; fg = '#ffffff'; icon = 'bi-exclamation-circle-fill'; }

        toast.style.backgroundColor = bg;
        toast.style.color = fg;
        toast.innerHTML = `
            <div style="display:flex; align-items:center; gap:10px;">
                <i class="bi ${icon}" style="font-size:1.15rem;"></i>
                <span>${message}</span>
            </div>
            <button type="button" style="background:none; border:none; color:rgba(255,255,255,0.8); cursor:pointer; font-size:1.1rem; line-height:1;" onclick="this.parentElement.remove();">&times;</button>
        `;

        container.appendChild(toast);
        requestAnimationFrame(() => {
            toast.style.transform = 'translateY(0)';
            toast.style.opacity = '1';
        });

        setTimeout(() => {
            toast.style.transform = 'translateY(-10px)';
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 4000);
    }
};

// DOM Init
document.addEventListener('DOMContentLoaded', function() {
    const appContainer = document.querySelector('.app-container');
    const sidebar = document.querySelector('.app-sidebar');
    const toggleBtn = document.querySelector('.sidebar-toggle-btn');
    const closeBtn = document.querySelector('.sidebar-close-btn');
    const desktopToggle = document.querySelector('.sidebar-desktop-toggle');

    function closeMobileDrawer() {
        if (sidebar) sidebar.classList.remove('show-sidebar');
        const bd = document.querySelector('.sidebar-backdrop');
        if (bd) bd.classList.remove('active');
    }

    if (sidebar && toggleBtn) {
        let backdrop = document.querySelector('.sidebar-backdrop');
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'sidebar-backdrop';
            document.body.appendChild(backdrop);
        }

        toggleBtn.addEventListener('click', function() {
            sidebar.classList.toggle('show-sidebar');
            backdrop.classList.toggle('active');
        });

        backdrop.addEventListener('click', closeMobileDrawer);
        if (closeBtn) closeBtn.addEventListener('click', closeMobileDrawer);

        // Close drawer after navigation on mobile/tablet
        sidebar.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', () => {
                if (window.innerWidth < 992) closeMobileDrawer();
            });
        });

        // Close drawer with Escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeMobileDrawer();
        });
    }

    // Desktop Collapsible Sidebar State
    if (appContainer && desktopToggle) {
        if (localStorage.getItem('edusync_sidebar_collapsed') === '1') {
            appContainer.classList.add('sidebar-collapsed');
        }
        desktopToggle.addEventListener('click', function() {
            appContainer.classList.toggle('sidebar-collapsed');
            localStorage.setItem('edusync_sidebar_collapsed', appContainer.classList.contains('sidebar-collapsed') ? '1' : '0');
        });
    }

    // Ensure every data table is safely wrapped for mobile horizontal scroll without page overflow
    document.querySelectorAll('table.table, table.table-custom').forEach(tbl => {
        if (!tbl.closest('.table-responsive')) {
            const wrapper = document.createElement('div');
            wrapper.className = 'table-responsive';
            tbl.parentNode.insertBefore(wrapper, tbl);
            wrapper.appendChild(tbl);
        }
    });
});
