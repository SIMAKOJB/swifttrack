class AdminDashboard {
    constructor() {
        this.currentView = 'dashboard';
        this.map = null;
        this.markers = [];
        this.users = [];
        this.parcels = [];
        this.couriers = [];
        this.updateInterval = null;
        this.init();
    }

    init() {
        this.setupEventListeners();
        this.loadCurrentView();
        this.loadInitialData();
        this.setupRealTimeUpdates();
    }

    setupEventListeners() {
        document.querySelectorAll('.menu-item').forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                const view = item.getAttribute('data-view');
                this.switchView(view);
            });
        });

        const addUserBtn = document.getElementById('add-user-btn');
        if (addUserBtn) {
            addUserBtn.addEventListener('click', () => {
                this.showUserModal();
            });
        }

        const userForm = document.getElementById('user-form');
        if (userForm) {
            userForm.addEventListener('submit', (e) => {
                e.preventDefault();
                this.saveUser();
            });
        }

        document.querySelectorAll('.modal-close').forEach(closeBtn => {
            closeBtn.addEventListener('click', (e) => {
                const modal = e.target.closest('.modal');
                this.hideModal(modal);
            });
        });

        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', (e) => {
                if (e.target === modal) {
                    this.hideModal(modal);
                }
            });
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal.active').forEach(modal => {
                    this.hideModal(modal);
                });
            }
        });

        const navUser = document.querySelector('.nav-user');
        if (navUser) {
            navUser.addEventListener('click', (e) => {
                e.stopPropagation();
                document.querySelector('.user-dropdown').classList.toggle('active');
            });
        }

        const logoutBtn = document.getElementById('logout-btn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', () => {
                this.logout();
            });
        }

        document.addEventListener('click', () => {
            const dropdown = document.querySelector('.user-dropdown');
            if (dropdown) {
                dropdown.classList.remove('active');
            }
        });

        const refreshTracking = document.getElementById('refresh-tracking');
        if (refreshTracking) {
            refreshTracking.addEventListener('click', () => {
                this.loadTrackingData();
            });
        }

        const searchUsers = document.getElementById('search-users');
        if (searchUsers) {
            searchUsers.addEventListener('input', (e) => {
                this.filterUsers(e.target.value);
            });
        }
    }

    async loadInitialData() {
        try {
            await Promise.all([
                this.loadDashboardStats(),
                this.loadUsers(),
                this.loadParcels(),
                this.loadCouriers()
            ]);
            
            if (this.currentView === 'tracking') {
                setTimeout(() => {
                    this.initMap();
                    this.loadTrackingData();
                }, 100);
            }
        } catch (error) {
            console.error('Error loading initial data:', error);
            this.showError('Failed to load initial data');
        }
    }

    async loadDashboardStats() {
        try {
            const response = await fetch('../api/dashboard_stats.php');
            const data = await response.json();
            
            if (data.success) {
                this.updateDashboardStats(data.data);
            }
        } catch (error) {
            console.error('Error loading dashboard stats:', error);
        }
    }

    updateDashboardStats(stats) {
        const statCards = document.querySelectorAll('.stat-card');
        if (statCards.length >= 4) {
            statCards[0].querySelector('h3').textContent = stats.total_users || 0;
            statCards[1].querySelector('h3').textContent = stats.total_parcels || 0;
            statCards[2].querySelector('h3').textContent = stats.active_couriers || 0;
            statCards[3].querySelector('h3').textContent = stats.today_issues || 0;
        }
    }

    async loadUsers() {
        try {
            const response = await fetch('../api/users.php');
            const data = await response.json();
            
            if (data.success) {
                this.users = data.data || [];
                this.renderUsersTable();
            }
        } catch (error) {
            console.error('Error loading users:', error);
            this.showError('Failed to load users');
        }
    }

    renderUsersTable() {
        const tbody = document.querySelector('#users-view tbody');
        if (!tbody) return;
        
        tbody.innerHTML = '';

        if (this.users.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="7" class="empty-state">
                        <i class="fas fa-users"></i>
                        <p>No users found</p>
                    </td>
                </tr>
            `;
            return;
        }

        this.users.forEach(user => {
            const row = document.createElement('tr');
            const avatarUrl = `https://ui-avatars.com/api/?name=${encodeURIComponent(user.full_name)}&background=d946ef&color=fff&size=128`;
            
            row.innerHTML = `
                <td><input type="checkbox" class="user-checkbox" value="${user.id}"></td>
                <td>
                    <div class="user-cell">
                        <img src="${avatarUrl}" alt="${user.full_name}">
                        <div>
                            <strong>${this.escapeHtml(user.full_name)}</strong>
                            <span>@${this.escapeHtml(user.username)}</span>
                        </div>
                    </div>
                </td>
                <td>${this.escapeHtml(user.email)}</td>
                <td><span class="role-badge ${user.role}">${this.escapeHtml(user.role)}</span></td>
                <td><span class="status-badge ${user.is_active ? 'active' : 'inactive'}">${user.is_active ? 'Active' : 'Inactive'}</span></td>
                <td>${this.formatDate(user.created_at)}</td>
                <td>
                    <div class="action-buttons">
                        <button class="btn-icon edit-user" data-id="${user.id}" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn-icon delete-user" data-id="${user.id}" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </td>
            `;
            tbody.appendChild(row);
        });

        this.setupUserActions();
    }

    setupUserActions() {
        document.querySelectorAll('.edit-user').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const userId = e.target.closest('.edit-user').getAttribute('data-id');
                this.editUser(userId);
            });
        });

        document.querySelectorAll('.delete-user').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const userId = e.target.closest('.delete-user').getAttribute('data-id');
                this.deleteUser(userId);
            });
        });
    }

    async saveUser() {
        const form = document.getElementById('user-form');
        const formData = new FormData(form);
        const editId = form.getAttribute('data-edit-id');
        
        const userData = {
            full_name: formData.get('full_name'),
            username: formData.get('username'),
            email: formData.get('email'),
            phone: formData.get('phone'),
            role: formData.get('role'),
            status: formData.get('status'),
            password: formData.get('password')
        };
        
        try {
            const url = editId ? `../api/users.php?id=${editId}` : '../api/users.php';
            const method = editId ? 'PUT' : 'POST';
            
            const response = await fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(userData)
            });
            
            const data = await response.json();
            
            if (data.success) {
                this.hideModal(document.getElementById('user-modal'));
                form.reset();
                form.removeAttribute('data-edit-id');
                await this.loadUsers();
                this.showSuccess(editId ? 'User updated successfully' : 'User created successfully');
            } else {
                this.showError(data.message || 'Operation failed');
            }
        } catch (error) {
            console.error('Error saving user:', error);
            this.showError('Failed to save user');
        }
    }

    async editUser(userId) {
        const user = this.users.find(u => u.id == userId);
        if (!user) return;

        const modal = document.getElementById('user-modal');
        const form = document.getElementById('user-form');
        
        document.getElementById('user-modal-title').textContent = 'Edit User';
        form.setAttribute('data-edit-id', userId);
        
        form.querySelector('[name="full_name"]').value = user.full_name;
        form.querySelector('[name="username"]').value = user.username;
        form.querySelector('[name="email"]').value = user.email;
        form.querySelector('[name="phone"]').value = user.phone || '';
        form.querySelector('[name="role"]').value = user.role;
        form.querySelector('[name="status"]').value = user.is_active ? 'active' : 'inactive';
        form.querySelector('[name="password"]').value = '';
        form.querySelector('[name="password"]').removeAttribute('required');
        
        this.showModal(modal);
    }

    async deleteUser(userId) {
        if (!confirm('Are you sure you want to delete this user? This action cannot be undone.')) {
            return;
        }

        try {
            const response = await fetch(`../api/users.php?id=${userId}`, {
                method: 'DELETE'
            });
            
            const data = await response.json();
            
            if (data.success) {
                await this.loadUsers();
                this.showSuccess('User deleted successfully');
            } else {
                this.showError(data.message || 'Failed to delete user');
            }
        } catch (error) {
            console.error('Error deleting user:', error);
            this.showError('Failed to delete user');
        }
    }

    filterUsers(searchTerm) {
        const term = searchTerm.toLowerCase().trim();
        const filteredUsers = this.users.filter(user => 
            user.full_name.toLowerCase().includes(term) ||
            user.email.toLowerCase().includes(term) ||
            user.username.toLowerCase().includes(term) ||
            user.role.toLowerCase().includes(term)
        );
        
        this.renderFilteredUsers(filteredUsers);
    }

    renderFilteredUsers(users) {
        const tbody = document.querySelector('#users-view tbody');
        if (!tbody) return;
        
        tbody.innerHTML = '';

        if (users.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="7" class="empty-state">
                        <i class="fas fa-search"></i>
                        <p>No users match your search</p>
                    </td>
                </tr>
            `;
            return;
        }

        users.forEach(user => {
            const row = document.createElement('tr');
            const avatarUrl = `https://ui-avatars.com/api/?name=${encodeURIComponent(user.full_name)}&background=d946ef&color=fff&size=128`;
            
            row.innerHTML = `
                <td><input type="checkbox" class="user-checkbox" value="${user.id}"></td>
                <td>
                    <div class="user-cell">
                        <img src="${avatarUrl}" alt="${user.full_name}">
                        <div>
                            <strong>${this.escapeHtml(user.full_name)}</strong>
                            <span>@${this.escapeHtml(user.username)}</span>
                        </div>
                    </div>
                </td>
                <td>${this.escapeHtml(user.email)}</td>
                <td><span class="role-badge ${user.role}">${this.escapeHtml(user.role)}</span></td>
                <td><span class="status-badge ${user.is_active ? 'active' : 'inactive'}">${user.is_active ? 'Active' : 'Inactive'}</span></td>
                <td>${this.formatDate(user.created_at)}</td>
                <td>
                    <div class="action-buttons">
                        <button class="btn-icon edit-user" data-id="${user.id}" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn-icon delete-user" data-id="${user.id}" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </td>
            `;
            tbody.appendChild(row);
        });

        this.setupUserActions();
    }

    async loadParcels() {
        try {
            const response = await fetch('../api/parcels.php');
            const data = await response.json();
            
            if (data.success) {
                this.parcels = data.data || [];
            }
        } catch (error) {
            console.error('Error loading parcels:', error);
        }
    }

    async loadCouriers() {
        try {
            const response = await fetch('../api/couriers.php');
            const data = await response.json();
            
            if (data.success) {
                this.couriers = data.data || [];
            }
        } catch (error) {
            console.error('Error loading couriers:', error);
        }
    }

    async loadTrackingData() {
        const trackingList = document.querySelector('.tracking-list');
        if (!trackingList) return;
        
        trackingList.innerHTML = '<div class="loading"><div class="loading-spinner"></div></div>';

        try {
            const response = await fetch('../api/tracking.php');
            const data = await response.json();
            
            if (data.success) {
                const parcels = data.data || [];
                this.renderTrackingList(parcels);
                this.updateMapWithParcels(parcels);
            } else {
                throw new Error(data.message);
            }
        } catch (error) {
            console.error('Error loading tracking data:', error);
            trackingList.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-exclamation-triangle"></i>
                    <p>Failed to load tracking data</p>
                </div>
            `;
        }
    }

    renderTrackingList(parcels) {
        const trackingList = document.querySelector('.tracking-list');
        if (!trackingList) return;
        
        trackingList.innerHTML = '';

        if (parcels.length === 0) {
            trackingList.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-box-open"></i>
                    <p>No parcels in transit</p>
                </div>
            `;
            return;
        }

        parcels.forEach(parcel => {
            const item = document.createElement('div');
            item.className = 'tracking-item';
            item.setAttribute('data-id', parcel.id);
            
            const statusClass = parcel.status.replace('_', '-');
            
            item.innerHTML = `
                <div class="tracking-info">
                    <h4>${this.escapeHtml(parcel.tracking_number)}</h4>
                    <p>${this.escapeHtml(parcel.sender_name)} → ${this.escapeHtml(parcel.receiver_name)}</p>
                    <div class="tracking-status ${statusClass}">
                        <i class="fas fa-${this.getStatusIcon(parcel.status)}"></i>
                        ${this.formatStatus(parcel.status)}
                    </div>
                </div>
            `;
            
            item.addEventListener('click', () => {
                this.selectTrackingItem(item, parcel);
            });
            
            trackingList.appendChild(item);
        });
    }

    getStatusIcon(status) {
        const icons = {
            'pending': 'clock',
            'picked': 'box',
            'in_transit': 'truck',
            'out_for_delivery': 'shipping-fast',
            'delivered': 'check-circle',
            'cancelled': 'times-circle'
        };
        return icons[status] || 'box';
    }

    formatStatus(status) {
        return status.split('_').map(word => 
            word.charAt(0).toUpperCase() + word.slice(1)
        ).join(' ');
    }

    initMap() {
        if (this.map) {
            this.map.remove();
        }

        const mapElement = document.getElementById('live-map');
        if (!mapElement) return;

        this.map = L.map('live-map').setView([-1.2921, 36.8219], 12);
        
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors',
            maxZoom: 19
        }).addTo(this.map);

        this.markers = [];
    }

    updateMapWithParcels(parcels) {
        if (!this.map) return;

        this.markers.forEach(marker => this.map.removeLayer(marker));
        this.markers = [];

        const validParcels = parcels.filter(p => p.latitude && p.longitude);

        if (validParcels.length === 0) {
            return;
        }

        validParcels.forEach(parcel => {
            const color = this.getStatusColor(parcel.status);
            
            const icon = L.divIcon({
                html: `<div style="background: ${color}; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 3px solid white; box-shadow: 0 2px 8px rgba(0,0,0,0.3);">
                    <i class="fas fa-${this.getStatusIcon(parcel.status)}" style="color: white; font-size: 14px;"></i>
                </div>`,
                className: '',
                iconSize: [32, 32],
                iconAnchor: [16, 16]
            });

            const marker = L.marker([parseFloat(parcel.latitude), parseFloat(parcel.longitude)], {icon})
                .addTo(this.map)
                .bindPopup(`
                    <div style="min-width: 200px;">
                        <strong>${this.escapeHtml(parcel.tracking_number)}</strong><br>
                        <small>${this.escapeHtml(parcel.sender_name)} → ${this.escapeHtml(parcel.receiver_name)}</small><br>
                        <span style="color: ${color}; font-weight: 600;">${this.formatStatus(parcel.status)}</span>
                    </div>
                `);

            this.markers.push(marker);
        });

        if (this.markers.length > 0) {
            const group = new L.featureGroup(this.markers);
            this.map.fitBounds(group.getBounds().pad(0.2));
        }
    }

    getStatusColor(status) {
        const colors = {
            'pending': '#6b7280',
            'picked': '#06b6d4',
            'in_transit': '#f59e0b',
            'out_for_delivery': '#d946ef',
            'delivered': '#10b981',
            'cancelled': '#ef4444'
        };
        return colors[status] || '#6b7280';
    }

    selectTrackingItem(item, parcel) {
        document.querySelectorAll('.tracking-item').forEach(i => {
            i.classList.remove('active');
        });
        item.classList.add('active');
        
        if (parcel && parcel.latitude && parcel.longitude && this.map) {
            this.map.setView([parseFloat(parcel.latitude), parseFloat(parcel.longitude)], 15);
        }
    }

    switchView(viewName) {
        document.querySelectorAll('.view').forEach(view => {
            view.classList.remove('active');
        });
        
        document.querySelectorAll('.menu-item').forEach(item => {
            item.classList.remove('active');
        });

        const targetView = document.getElementById(`${viewName}-view`);
        if (targetView) {
            targetView.classList.add('active');
            const menuItem = document.querySelector(`[data-view="${viewName}"]`);
            if (menuItem) {
                menuItem.classList.add('active');
            }
            
            const pageTitle = document.getElementById('page-title');
            if (pageTitle) {
                pageTitle.textContent = this.getPageTitle(viewName);
            }
            
            this.currentView = viewName;
            localStorage.setItem('admin-current-view', viewName);
            
            if (viewName === 'tracking') {
                setTimeout(() => {
                    if (!this.map) {
                        this.initMap();
                    }
                    this.loadTrackingData();
                }, 100);
            } else if (viewName === 'users') {
                this.loadUsers();
            } else if (viewName === 'dashboard') {
                this.loadDashboardStats();
            }
        }
    }

    getPageTitle(viewName) {
        const titles = {
            'dashboard': 'Dashboard Overview',
            'tracking': 'Live Parcel Tracking',
            'users': 'User Management',
            'parcels': 'Parcel Management',
            'couriers': 'Courier Management',
            'analytics': 'Performance Analytics',
            'reports': 'Reports & Insights',
            'settings': 'System Settings',
            'security': 'Security Dashboard'
        };
        return titles[viewName] || 'Admin Panel';
    }

    showUserModal() {
        const modal = document.getElementById('user-modal');
        const form = document.getElementById('user-form');
        
        document.getElementById('user-modal-title').textContent = 'Add New User';
        form.removeAttribute('data-edit-id');
        form.reset();
        form.querySelector('[name="password"]').setAttribute('required', 'required');
        
        this.showModal(modal);
    }

    showModal(modal) {
        if (modal) {
            modal.classList.add('active');
        }
    }

    hideModal(modal) {
        if (modal) {
            modal.classList.remove('active');
        }
    }

    setupRealTimeUpdates() {
        if (this.updateInterval) {
            clearInterval(this.updateInterval);
        }

        this.updateInterval = setInterval(() => {
            if (this.currentView === 'dashboard') {
                this.loadDashboardStats();
            } else if (this.currentView === 'tracking') {
                this.loadTrackingData();
            }
        }, 30000);
    }

    showSuccess(message) {
        this.showNotification(message, 'success');
    }

    showError(message) {
        this.showNotification(message, 'error');
    }

    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification notification-${type}`;
        
        const colors = {
            success: '#10b981',
            error: '#ef4444',
            info: '#06b6d4'
        };
        
        notification.style.cssText = `
            position: fixed;
            top: 100px;
            right: 30px;
            padding: 1.25rem 1.75rem;
            background: ${colors[type] || colors.info};
            color: white;
            border-radius: 12px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.3);
            z-index: 3000;
            max-width: 350px;
            font-weight: 500;
            animation: slideIn 0.3s ease;
        `;
        notification.textContent = message;
        
        document.body.appendChild(notification);
        
        setTimeout(() => {
            notification.style.animation = 'slideOut 0.3s ease';
            setTimeout(() => {
                notification.remove();
            }, 300);
        }, 5000);
    }

    async logout() {
        if (!confirm('Are you sure you want to logout?')) return;
        
        try {
            const response = await fetch('../api/logout.php', {
                method: 'POST'
            });
            
            const data = await response.json();
            
            if (data.success) {
                window.location.href = '../index.html';
            }
        } catch (error) {
            console.error('Error logging out:', error);
            window.location.href = '../index.html';
        }
    }

    loadCurrentView() {
        const savedView = localStorage.getItem('admin-current-view') || 'dashboard';
        this.switchView(savedView);
    }

    formatDate(dateString) {
        const date = new Date(dateString);
        const options = { year: 'numeric', month: 'short', day: 'numeric' };
        return date.toLocaleDateString('en-US', options);
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

let adminDashboard;

document.addEventListener('DOMContentLoaded', () => {
    adminDashboard = new AdminDashboard();
});