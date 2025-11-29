class CarrierDashboard {
    constructor() {
        this.currentView = 'overview';
        this.overviewMap = null;
        this.navigationMap = null;
        this.isOnline = true;
        this.init();
    }

    init() {
        this.setupEventListeners();
        this.initMaps();
        this.loadCurrentView();
        this.startLocationUpdates();
    }

    setupEventListeners() {
        document.querySelectorAll('.menu-item').forEach(item => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                const view = item.getAttribute('data-view');
                this.switchView(view);
            });
        });

        document.getElementById('start-delivery-btn').addEventListener('click', () => {
            this.startDeliveryRun();
        });

        document.querySelectorAll('.delivery-item .btn, .delivery-row .btn-icon').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.handleDeliveryAction(e.target.closest('button'));
            });
        });

        document.getElementById('location-toggle').addEventListener('change', (e) => {
            this.toggleLocationSharing(e.target.checked);
        });

        document.querySelectorAll('.status-option').forEach(option => {
            option.addEventListener('click', () => {
                this.updateDeliveryStatus(option.getAttribute('data-status'));
            });
        });

        document.querySelectorAll('.modal-close').forEach(closeBtn => {
            closeBtn.addEventListener('click', (e) => {
                const modal = e.target.closest('.modal');
                this.hideModal(modal);
            });
        });

        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.addEventListener('click', () => {
                this.filterDeliveries(tab.textContent);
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
        
        if (viewName === 'navigation') {
            this.updateNavigationMap();
        }
    }

    getPageTitle(viewName) {
        const titles = {
            'overview': 'Delivery Overview',
            'deliveries': 'My Deliveries',
            'navigation': 'Live Navigation',
            'routes': 'Delivery Routes',
            'schedule': 'Delivery Schedule',
            'performance': 'Performance Analytics',
            'scanner': 'Package Scanner',
            'support': 'Customer Support'
        };
        return titles[viewName] || 'Courier Dashboard';
    }

    initMaps() {
        this.overviewMap = L.map('overview-map').setView([40.7128, -74.0060], 13);
        this.navigationMap = L.map('navigation-map').setView([40.7128, -74.0060], 13);
        
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(this.overviewMap);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(this.navigationMap);

        const courierIcon = L.divIcon({
            html: '<i class="fas fa-truck" style="color: #10b981; font-size: 24px;"></i>',
            className: 'courier-marker',
            iconSize: [30, 30],
            iconAnchor: [15, 15]
        });

        L.marker([40.7128, -74.0060], {icon: courierIcon})
            .addTo(this.overviewMap)
            .bindPopup('Your Current Location')
            .openPopup();

        L.marker([40.7589, -73.9851])
            .addTo(this.overviewMap)
            .bindPopup('Next Delivery: #ST20241215045');

        L.marker([40.7282, -73.9942])
            .addTo(this.overviewMap)
            .bindPopup('Delivery: #ST20241215046');

        this.setupNavigationRoute();
    }

    setupNavigationRoute() {
        const routeCoordinates = [
            [40.7128, -74.0060],
            [40.7589, -73.9851],
            [40.7282, -73.9942]
        ];

        L.polyline(routeCoordinates, {
            color: '#10b981',
            weight: 4,
            opacity: 0.7,
            dashArray: '10, 10'
        }).addTo(this.navigationMap);

        const courierIcon = L.divIcon({
            html: '<i class="fas fa-truck" style="color: #10b981; font-size: 24px;"></i>',
            className: 'courier-marker',
            iconSize: [30, 30],
            iconAnchor: [15, 15]
        });

        L.marker([40.7128, -74.0060], {icon: courierIcon})
            .addTo(this.navigationMap)
            .bindPopup('Current Position');

        routeCoordinates.forEach((coord, index) => {
            if (index > 0) {
                L.marker(coord)
                    .addTo(this.navigationMap)
                    .bindPopup(`Stop ${index}: Delivery Location`);
            }
        });
    }

    startDeliveryRun() {
        this.showNotification('Delivery run started! Tracking your route...', 'success');
        document.getElementById('start-delivery-btn').innerHTML = '<i class="fas fa-stop-circle"></i> End Delivery Run';
        document.getElementById('start-delivery-btn').classList.remove('btn-primary');
        document.getElementById('start-delivery-btn').classList.add('btn-danger');
        
        document.getElementById('start-delivery-btn').onclick = () => {
            this.endDeliveryRun();
        };
    }

    endDeliveryRun() {
        this.showNotification('Delivery run completed! Summary generated.', 'info');
        document.getElementById('start-delivery-btn').innerHTML = '<i class="fas fa-play-circle"></i> Start Delivery Run';
        document.getElementById('start-delivery-btn').classList.remove('btn-danger');
        document.getElementById('start-delivery-btn').classList.add('btn-primary');
        
        document.getElementById('start-delivery-btn').onclick = () => {
            this.startDeliveryRun();
        };
    }

    handleDeliveryAction(button) {
        const action = button.getAttribute('title') || button.textContent.trim();
        
        switch(action) {
            case 'Start Delivery':
            case 'Start':
                this.startDelivery(button);
                break;
            case 'Update Status':
            case 'Navigate':
                this.showDeliveryModal();
                break;
            case 'Contact':
                this.contactCustomer(button);
                break;
        }
    }

    startDelivery(button) {
        const deliveryItem = button.closest('.delivery-item, .delivery-row');
        const trackingId = deliveryItem.querySelector('h4').textContent;
        
        this.showNotification(`Starting delivery: ${trackingId}`, 'success');
        
        button.innerHTML = '<i class="fas fa-truck-loading"></i> In Progress';
        button.classList.remove('btn-primary', 'btn-outline');
        button.classList.add('btn-warning');
        button.disabled = true;
    }

    showDeliveryModal() {
        const modal = document.querySelector('.delivery-modal');
        modal.classList.add('active');
    }

    hideModal(modal) {
        modal.classList.remove('active');
    }

    updateDeliveryStatus(status) {
        const statusMap = {
            'picked': { text: 'Picked Up', class: 'info' },
            'transit': { text: 'In Transit', class: 'warning' },
            'delivered': { text: 'Delivered', class: 'success' },
            'issue': { text: 'Issue Reported', class: 'danger' }
        };
        
        const statusInfo = statusMap[status];
        this.showNotification(`Status updated to: ${statusInfo.text}`, statusInfo.class);
        this.hideModal(document.querySelector('.delivery-modal'));
    }

    contactCustomer(button) {
        const customerCell = button.closest('tr').querySelector('.customer-cell');
        const phoneNumber = customerCell.querySelector('span').textContent;
        
        this.showNotification(`Calling customer: ${phoneNumber}`, 'info');
    }

    toggleLocationSharing(enabled) {
        this.isOnline = enabled;
        const statusIndicator = document.querySelector('.status-indicator');
        
        if (enabled) {
            statusIndicator.innerHTML = '<i class="fas fa-circle"></i><span>Online</span>';
            statusIndicator.classList.add('online');
            this.showNotification('Location sharing enabled', 'success');
        } else {
            statusIndicator.innerHTML = '<i class="fas fa-circle"></i><span>Offline</span>';
            statusIndicator.classList.remove('online');
            this.showNotification('Location sharing disabled', 'warning');
        }
    }

    filterDeliveries(filter) {
        const rows = document.querySelectorAll('.delivery-row');
        rows.forEach(row => {
            const status = row.querySelector('.status-badge').textContent.toLowerCase();
            const filterText = filter.toLowerCase();
            
            if (filterText.includes('all') || filterText.includes(status)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    }

    startLocationUpdates() {
        if (navigator.geolocation) {
            navigator.geolocation.watchPosition(
                (position) => {
                    this.updateCourierLocation(position);
                },
                (error) => {
                    console.error('Geolocation error:', error);
                },
                {
                    enableHighAccuracy: true,
                    timeout: 5000,
                    maximumAge: 0
                }
            );
        }
    }

    updateCourierLocation(position) {
        const { latitude, longitude } = position.coords;
        
        if (this.overviewMap) {
            this.overviewMap.setView([latitude, longitude], 15);
        }
        
        if (this.navigationMap) {
            this.navigationMap.setView([latitude, longitude], 15);
        }
    }

    updateNavigationMap() {
        if (this.navigationMap) {
            setTimeout(() => {
                this.navigationMap.invalidateSize();
            }, 100);
        }
    }

    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification notification-${type}`;
        notification.innerHTML = `
            <div class="notification-content">
                <i class="fas fa-${this.getNotificationIcon(type)}"></i>
                <span>${message}</span>
            </div>
            <button class="notification-close">&times;</button>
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
        }, 3000);
        
        notification.querySelector('.notification-close').addEventListener('click', () => {
            notification.classList.remove('show');
            setTimeout(() => {
                notification.remove();
            }, 300);
        });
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
        const savedView = localStorage.getItem('carrier-current-view') || 'overview';
        this.switchView(savedView);
    }
}

const carrierDashboard = new CarrierDashboard();

document.addEventListener('DOMContentLoaded', () => {
    carrierDashboard.init();
});