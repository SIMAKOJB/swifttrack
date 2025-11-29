class CustomerDashboard {
    constructor() {
        this.currentView = 'overview';
        this.overviewMap = null;
        this.trackingMap = null;
        this.userData = null;
        this.packages = [];
        this.notifications = [];
        this.init();
    }

    async init() {
        await this.loadUserData();
        this.setupEventListeners();
        this.initMaps();
        this.loadCurrentView();
        this.setupPackageTracking();
        this.loadPackages();
        this.loadNotifications();
    }

    async loadUserData() {
        try {
            const response = await fetch('../api/get_user_data.php');
            const data = await response.json();
            
            if (data.success) {
                this.userData = data.user;
                this.updateUserInterface();
            } else {
                console.error('Failed to load user data');
            }
        } catch (error) {
            console.error('Error loading user data:', error);
        }
    }

    async loadPackages() {
        try {
            const response = await fetch('../api/get_user_packages.php');
            const data = await response.json();
            
            if (data.success) {
                this.packages = data.packages;
                this.updatePackagesInterface();
                this.updateStats();
            }
        } catch (error) {
            console.error('Error loading packages:', error);
        }
    }

    async loadNotifications() {
        try {
            const response = await fetch('../api/get_notifications.php');
            const data = await response.json();
            
            if (data.success) {
                this.notifications = data.notifications;
                this.updateNotificationsInterface();
            }
        } catch (error) {
            console.error('Error loading notifications:', error);
        }
    }

    updateUserInterface() {
        if (this.userData) {
            document.getElementById('logged-user-name').textContent = this.userData.full_name;
            document.getElementById('welcome-message').textContent = `Welcome back, ${this.userData.full_name.split(' ')[0]}! 👋`;
        }
    }

    updatePackagesInterface() {
        const packagesCount = this.packages.length;
        const activePackages = this.packages.filter(pkg => 
            pkg.status === 'in_transit' || pkg.status === 'out_for_delivery'
        ).length;

        document.getElementById('packages-count').textContent = packagesCount;
        document.getElementById('active-packages-count').textContent = `${activePackages} items`;

        this.renderActivePackages();
        this.renderAllPackages();
        this.updateTrackingSelect();
        this.renderRecentActivity();
    }

    updateStats() {
        const totalShipments = this.packages.length;
        const deliveredCount = this.packages.filter(pkg => pkg.status === 'delivered').length;
        const inTransitCount = this.packages.filter(pkg => pkg.status === 'in_transit').length;
        const outForDeliveryCount = this.packages.filter(pkg => pkg.status === 'out_for_delivery').length;
        const pendingCount = this.packages.filter(pkg => pkg.status === 'pending').length;

        const thisWeek = new Date();
        thisWeek.setDate(thisWeek.getDate() - 7);
        const deliveredThisWeek = this.packages.filter(pkg => 
            pkg.status === 'delivered' && new Date(pkg.updated_at) >= thisWeek
        ).length;

        document.getElementById('total-shipments').textContent = totalShipments;
        document.getElementById('delivered-count').textContent = deliveredCount;
        document.getElementById('in-transit-count').textContent = inTransitCount + outForDeliveryCount;
        document.getElementById('delivered-week').textContent = deliveredThisWeek;
        document.getElementById('pending-count').textContent = pendingCount;

        const packagesSummary = `You have ${inTransitCount + outForDeliveryCount} packages in transit and ${deliveredThisWeek} delivered this week`;
        document.getElementById('packages-summary').textContent = packagesSummary;
    }

    renderActivePackages() {
        const container = document.getElementById('active-packages-list');
        const activePackages = this.packages.filter(pkg => 
            pkg.status === 'in_transit' || pkg.status === 'out_for_delivery'
        ).slice(0, 2);

        container.innerHTML = activePackages.map(pkg => `
            <div class="package-card ${pkg.status === 'out_for_delivery' ? 'urgent' : ''}">
                <div class="package-header">
                    <div class="package-info">
                        <h4>${pkg.tracking_number}</h4>
                        <p>From: ${pkg.sender_name}</p>
                    </div>
                    <div class="package-status ${this.getStatusClass(pkg.status)}">
                        <i class="fas ${this.getStatusIcon(pkg.status)}"></i>
                        ${this.formatStatus(pkg.status)}
                    </div>
                </div>
                <div class="package-details">
                    <div class="detail">
                        <span class="label">Estimated Delivery:</span>
                        <span class="value ${pkg.status === 'out_for_delivery' ? 'today' : ''}">
                            ${this.getEstimatedDelivery(pkg)}
                        </span>
                    </div>
                    <div class="detail">
                        <span class="label">Current Location:</span>
                        <span class="value">${pkg.current_location || 'In transit'}</span>
                    </div>
                </div>
                <div class="package-actions">
                    <button class="btn btn-sm btn-outline" onclick="customerDashboard.startLiveTracking('${pkg.tracking_number}')">
                        <i class="fas fa-map-marker-alt"></i> Track
                    </button>
                    <button class="btn btn-sm btn-outline">
                        <i class="fas fa-eye"></i> Details
                    </button>
                </div>
            </div>
        `).join('');
    }

    renderAllPackages() {
        const container = document.getElementById('all-packages-container');
        container.innerHTML = this.packages.map(pkg => `
            <div class="package-item">
                <div class="package-main">
                    <div class="package-tracking">
                        <strong>${pkg.tracking_number}</strong>
                        <span>${pkg.sender_name} • ${pkg.dimensions || 'Package'}</span>
                    </div>
                    <div class="package-status ${this.getStatusClass(pkg.status)}">
                        <i class="fas ${this.getStatusIcon(pkg.status)}"></i>
                        ${this.formatStatus(pkg.status)}
                    </div>
                    <div class="package-eta">
                        <span class="eta-label">Est. Delivery</span>
                        <span class="eta-time ${pkg.status === 'out_for_delivery' ? 'today' : ''}">
                            ${this.getEstimatedDelivery(pkg)}
                        </span>
                    </div>
                </div>
            </div>
        `).join('');

        this.attachPackageEventListeners();
    }

    renderRecentActivity() {
        const container = document.getElementById('recent-activity-list');
        const recentActivities = this.generateRecentActivities();
        
        container.innerHTML = recentActivities.map(activity => `
            <div class="activity-item">
                <div class="activity-icon ${activity.type}">
                    <i class="fas ${activity.icon}"></i>
                </div>
                <div class="activity-content">
                    <p>${activity.message}</p>
                    <span>${activity.time}</span>
                </div>
            </div>
        `).join('');
    }

    generateRecentActivities() {
        const activities = [];
        const now = new Date();
        
        this.packages.slice(0, 3).forEach(pkg => {
            if (pkg.status === 'delivered') {
                activities.push({
                    type: 'delivered',
                    icon: 'fa-check',
                    message: `Package <strong>${pkg.tracking_number}</strong> was delivered`,
                    time: '2 hours ago'
                });
            } else if (pkg.status === 'out_for_delivery') {
                activities.push({
                    type: 'in-transit',
                    icon: 'fa-truck',
                    message: `Package <strong>${pkg.tracking_number}</strong> is out for delivery`,
                    time: '4 hours ago'
                });
            }
        });

        return activities.length > 0 ? activities : [{
            type: 'notification',
            icon: 'fa-bell',
            message: 'No recent activity',
            time: 'Just now'
        }];
    }

    updateNotificationsInterface() {
        const container = document.getElementById('notification-list');
        const countElement = document.getElementById('notification-count');
        const unreadCount = this.notifications.filter(n => !n.is_read).length;

        countElement.textContent = `${unreadCount} new`;

        container.innerHTML = this.notifications.map(notification => `
            <div class="notification-item ${notification.is_read ? '' : 'unread'}">
                <div class="notification-icon ${notification.type === 'delivery' ? 'delivery' : 'success'}">
                    <i class="fas ${notification.type === 'delivery' ? 'fa-truck' : 'fa-check-circle'}"></i>
                </div>
                <div class="notification-content">
                    <p>${notification.message}</p>
                    <span>${this.formatTime(notification.created_at)}</span>
                </div>
            </div>
        `).join('');
    }

    updateTrackingSelect() {
        const select = document.getElementById('tracking-package-select');
        const activePackages = this.packages.filter(pkg => 
            pkg.status === 'in_transit' || pkg.status === 'out_for_delivery'
        );

        select.innerHTML = '<option value="">Select a package to track</option>' +
            activePackages.map(pkg => `
                <option value="${pkg.tracking_number}">
                    ${pkg.tracking_number} - ${this.formatStatus(pkg.status)}
                </option>
            `).join('');
    }

    setupEventListeners() {
        document.querySelectorAll('.menu-item').forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                const view = item.getAttribute('data-view');
                this.switchView(view);
            });
        });

        document.getElementById('new-shipment-btn').addEventListener('click', () => {
            this.switchView('new-shipment');
        });

        document.getElementById('refresh-btn').addEventListener('click', () => {
            this.loadPackages();
            this.loadNotifications();
            this.showNotification('Data refreshed successfully', 'success');
        });

        document.querySelector('.nav-notifications').addEventListener('click', () => {
            this.toggleNotificationCenter();
        });

        document.getElementById('tracking-package-select').addEventListener('change', (e) => {
            this.updateLiveTracking(e.target.value);
        });

        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.addEventListener('click', () => {
                this.filterPackages(tab.getAttribute('data-filter'));
            });
        });

        document.getElementById('new-shipment-form').addEventListener('submit', (e) => {
            e.preventDefault();
            this.createNewShipment(new FormData(e.target));
        });

        document.getElementById('package-search').addEventListener('input', (e) => {
            this.searchPackages(e.target.value);
        });
    }

    attachPackageEventListeners() {
        document.querySelectorAll('.package-main').forEach(packageMain => {
            packageMain.addEventListener('click', () => {
                this.togglePackageDetails(packageMain.closest('.package-item'));
            });
        });
    }

    switchView(viewName) {
        document.querySelectorAll('.view').forEach(view => {
            view.classList.remove('active');
        });
        
        document.querySelectorAll('.menu-item').forEach(item => {
            item.classList.remove('active');
        });

        document.getElementById(`${viewName}-view`).classList.add('active');
        document.querySelector(`[data-view="${viewName}"]`).classList.add('active');
        
        document.getElementById('page-title').textContent = this.getPageTitle(viewName);
        
        this.currentView = viewName;
        
        if (viewName === 'tracking') {
            this.updateTrackingMap();
        }
    }

    getPageTitle(viewName) {
        const titles = {
            'overview': 'Package Overview',
            'packages': 'My Packages',
            'tracking': 'Live Package Tracking',
            'history': 'Shipment History',
            'new-shipment': 'Create New Shipment',
            'addresses': 'My Addresses',
            'support': 'Help & Support',
            'settings': 'Account Settings'
        };
        return titles[viewName] || 'Customer Dashboard';
    }

    initMaps() {
        this.overviewMap = L.map('overview-map').setView([40.7128, -74.0060], 13);
        this.trackingMap = L.map('live-tracking-map').setView([40.7128, -74.0060], 13);
        
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(this.overviewMap);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(this.trackingMap);

        this.setupOverviewMap();
        this.setupTrackingRoute();
    }

    setupOverviewMap() {
        const deliveryIcon = L.divIcon({
            html: '<i class="fas fa-truck" style="color: #3b82f6; font-size: 20px;"></i>',
            className: 'delivery-marker',
            iconSize: [30, 30],
            iconAnchor: [15, 15]
        });

        L.marker([40.7589, -73.9851], {icon: deliveryIcon})
            .addTo(this.overviewMap)
            .bindPopup('Delivery in Progress')
            .openPopup();

        L.marker([40.7128, -74.0060])
            .addTo(this.overviewMap)
            .bindPopup('Your Location');
    }

    setupTrackingRoute() {
        const routeCoordinates = [
            [40.7589, -73.9851],
            [40.7529, -73.9801],
            [40.7489, -73.9751],
            [40.7459, -73.9701],
            [40.7429, -73.9651],
            [40.7399, -73.9601],
            [40.7369, -73.9551],
            [40.7339, -73.9501],
            [40.7309, -73.9451],
            [40.7279, -73.9401],
            [40.7249, -73.9351],
            [40.7219, -73.9301],
            [40.7189, -73.9251],
            [40.7159, -73.9201],
            [40.7128, -74.0060]
        ];

        L.polyline(routeCoordinates, {
            color: '#3b82f6',
            weight: 4,
            opacity: 0.7
        }).addTo(this.trackingMap);
    }

    togglePackageDetails(packageItem) {
        packageItem.classList.toggle('expanded');
    }

    filterPackages(filter) {
        const packages = document.querySelectorAll('.package-item');
        packages.forEach(pkg => {
            const status = pkg.querySelector('.package-status').textContent.toLowerCase();
            
            if (filter === 'all' || filter.includes(status.replace(' ', '_'))) {
                pkg.style.display = '';
            } else {
                pkg.style.display = 'none';
            }
        });

        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.classList.remove('active');
        });
        event.target.classList.add('active');
    }

    searchPackages(query) {
        const packages = document.querySelectorAll('.package-item');
        const searchTerm = query.toLowerCase();

        packages.forEach(pkg => {
            const trackingNumber = pkg.querySelector('.package-tracking strong').textContent.toLowerCase();
            const senderInfo = pkg.querySelector('.package-tracking span').textContent.toLowerCase();

            if (trackingNumber.includes(searchTerm) || senderInfo.includes(searchTerm)) {
                pkg.style.display = '';
            } else {
                pkg.style.display = 'none';
            }
        });
    }

    setupPackageTracking() {
        document.addEventListener('click', (e) => {
            if (e.target.closest('.btn') && (e.target.textContent.includes('Track') || e.target.closest('.btn').textContent.includes('Track'))) {
                e.stopPropagation();
                const packageElement = e.target.closest('.package-card, .package-item');
                if (packageElement) {
                    const trackingNumber = packageElement.querySelector('h4, .package-tracking strong').textContent;
                    this.startLiveTracking(trackingNumber);
                }
            }
        });
    }

    startLiveTracking(trackingNumber) {
        this.switchView('tracking');
        document.getElementById('tracking-package-select').value = trackingNumber;
        this.updateLiveTracking(trackingNumber);
        this.showNotification(`Now tracking package ${trackingNumber}`, 'info');
    }

    updateLiveTracking(trackingNumber) {
        if (!trackingNumber) return;

        const package = this.packages.find(pkg => pkg.tracking_number === trackingNumber);
        if (!package) return;

        this.updateTrackingPackageInfo(package);
        this.updateDriverInfo(package);

        if (this.trackingMap) {
            this.trackingMap.setView([40.7589, -73.9851], 15);
            this.simulateDeliveryMovement();
        }
    }

    updateTrackingPackageInfo(package) {
        const container = document.getElementById('tracking-package-info');
        container.innerHTML = `
            <div class="info-item">
                <span class="info-label">Tracking Number</span>
                <span class="info-value">${package.tracking_number}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Status</span>
                <span class="info-value status-out-for-delivery">${this.formatStatus(package.status)}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Est. Delivery</span>
                <span class="info-value">${this.getEstimatedDelivery(package)}</span>
            </div>
            <div class="info-item">
                <span class="info-label">Courier</span>
                <span class="info-value">Mike Johnson</span>
            </div>
        `;
    }

    updateDriverInfo(package) {
        const container = document.getElementById('driver-info-content');
        container.innerHTML = `
            <div class="driver-card">
                <img src="../assets/images/driver-avatar.png" alt="Driver" class="driver-avatar">
                <div class="driver-details">
                    <strong>Mike Johnson</strong>
                    <span>Senior Courier</span>
                    <div class="driver-rating">
                        <i class="fas fa-star"></i>
                        <span>4.9 (128 reviews)</span>
                    </div>
                </div>
            </div>
            <div class="driver-actions">
                <button class="btn btn-sm btn-outline">
                    <i class="fas fa-phone"></i> Call
                </button>
                <button class="btn btn-sm btn-outline">
                    <i class="fas fa-comment"></i> Message
                </button>
            </div>
        `;
    }

    simulateDeliveryMovement() {
        let currentIndex = 0;
        const routeCoordinates = [
            [40.7589, -73.9851],
            [40.7529, -73.9801],
            [40.7489, -73.9751],
            [40.7459, -73.9701],
            [40.7429, -73.9651],
            [40.7399, -73.9601],
            [40.7369, -73.9551],
            [40.7339, -73.9501],
            [40.7309, -73.9451],
            [40.7279, -73.9401],
            [40.7249, -73.9351],
            [40.7219, -73.9301],
            [40.7189, -73.9251],
            [40.7159, -73.9201],
            [40.7128, -74.0060]
        ];

        const deliveryIcon = L.divIcon({
            html: '<i class="fas fa-truck" style="color: #3b82f6; font-size: 24px;"></i>',
            className: 'delivery-marker',
            iconSize: [30, 30],
            iconAnchor: [15, 15]
        });

        const marker = L.marker(routeCoordinates[0], {icon: deliveryIcon})
            .addTo(this.trackingMap)
            .bindPopup('Your package is on the way!');

        const interval = setInterval(() => {
            currentIndex++;
            if (currentIndex < routeCoordinates.length) {
                marker.setLatLng(routeCoordinates[currentIndex]);
                
                const distance = routeCoordinates.length - currentIndex - 1;
                marker.getPopup().setContent(`Your package - ${distance * 2} min away`);
                
                if (currentIndex === routeCoordinates.length - 1) {
                    marker.getPopup().setContent('Package delivered!');
                    clearInterval(interval);
                    this.showNotification('Your package has been delivered!', 'success');
                }
            } else {
                clearInterval(interval);
            }
        }, 2000);
    }

    updateTrackingMap() {
        if (this.trackingMap) {
            setTimeout(() => {
                this.trackingMap.invalidateSize();
            }, 100);
        }
    }

    toggleNotificationCenter() {
        const notificationCenter = document.querySelector('.notification-center');
        notificationCenter.classList.toggle('active');
    }

    trackQuickPackage() {
        const trackingInput = document.getElementById('quick-track-input');
        const trackingNumber = trackingInput.value.trim();
        
        if (trackingNumber) {
            const resultDiv = document.getElementById('quick-track-result');
            resultDiv.innerHTML = this.createTrackingResult(trackingNumber);
            trackingInput.value = '';
        }
    }

    createTrackingResult(trackingNumber) {
        return `
            <div class="package-card">
                <div class="package-header">
                    <div class="package-info">
                        <h4>${trackingNumber}</h4>
                        <p>Quick Track Result</p>
                    </div>
                    <div class="package-status out-for-delivery">
                        <i class="fas fa-truck"></i>
                        Out for Delivery
                    </div>
                </div>
                <div class="package-details">
                    <div class="detail">
                        <span class="label">Status:</span>
                        <span class="value">In transit to your location</span>
                    </div>
                    <div class="detail">
                        <span class="label">Est. Delivery:</span>
                        <span class="value today">Today by 8:00 PM</span>
                    </div>
                </div>
                <div class="package-actions">
                    <button class="btn btn-sm btn-primary" onclick="customerDashboard.startLiveTracking('${trackingNumber}')">
                        <i class="fas fa-map-marker-alt"></i> Live Track
                    </button>
                </div>
            </div>
        `;
    }

    async createNewShipment(formData) {
        try {
            const response = await fetch('../api/create_shipment.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            
            if (result.success) {
                this.showNotification('Shipment created successfully!', 'success');
                this.switchView('overview');
                this.loadPackages();
            } else {
                this.showNotification('Failed to create shipment: ' + result.message, 'danger');
            }
        } catch (error) {
            this.showNotification('Error creating shipment', 'danger');
            console.error('Error creating shipment:', error);
        }
    }

    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification-toast notification-${type}`;
        notification.innerHTML = `
            <div class="toast-content">
                <i class="fas fa-${this.getNotificationIcon(type)}"></i>
                <span>${message}</span>
            </div>
            <button class="toast-close">&times;</button>
        `;
        
        document.body.appendChild(notification);
        
        setTimeout(() => {
            notification.classList.add('show');
        }, 100);
        
        setTimeout(() => {
            notification.classList.remove('show');
            setTimeout(() => {
                notification.remove();
            }, 300);
        }, 4000);
        
        notification.querySelector('.toast-close').addEventListener('click', () => {
            notification.classList.remove('show');
            setTimeout(() => {
                notification.remove();
            }, 300);
        });
    }

    getStatusClass(status) {
        const classes = {
            'pending': 'in-transit',
            'in_transit': 'in-transit',
            'out_for_delivery': 'out-for-delivery',
            'delivered': 'delivered'
        };
        return classes[status] || 'in-transit';
    }

    getStatusIcon(status) {
        const icons = {
            'pending': 'fa-clock',
            'in_transit': 'fa-shipping-fast',
            'out_for_delivery': 'fa-truck',
            'delivered': 'fa-check-circle'
        };
        return icons[status] || 'fa-box';
    }

    formatStatus(status) {
        const statusMap = {
            'pending': 'Pending',
            'in_transit': 'In Transit',
            'out_for_delivery': 'Out for Delivery',
            'delivered': 'Delivered'
        };
        return statusMap[status] || status;
    }

    getEstimatedDelivery(package) {
        if (package.status === 'out_for_delivery') {
            return 'Today by 8:00 PM';
        } else if (package.estimated_delivery) {
            return new Date(package.estimated_delivery).toLocaleDateString();
        } else {
            return 'Calculating...';
        }
    }

    formatTime(timestamp) {
        const now = new Date();
        const time = new Date(timestamp);
        const diff = now - time;
        const hours = Math.floor(diff / (1000 * 60 * 60));
        
        if (hours < 1) return 'Just now';
        if (hours < 24) return `${hours} hours ago`;
        return `${Math.floor(hours / 24)} days ago`;
    }

    getNotificationIcon(type) {
        const icons = {
            'success': 'check-circle',
            'warning': 'exclamation-triangle',
            'danger': 'exclamation-circle',
            'info': 'info-circle'
        };
        return icons[type] || 'info-circle';
    }

    loadCurrentView() {
        const savedView = localStorage.getItem('customer-current-view') || 'overview';
        this.switchView(savedView);
    }
}

const customerDashboard = new CustomerDashboard();

function trackQuickPackage() {
    customerDashboard.trackQuickPackage();
}

document.addEventListener('DOMContentLoaded', () => {
    customerDashboard.init();
});