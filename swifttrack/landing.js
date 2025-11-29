class LandingPage {
    constructor() {
        this.init();
    }

    init() {
        this.setupEventListeners();
        this.initDemoMap();
        this.setupSmoothScroll();
        this.setupNavbarScroll();
    }

    setupEventListeners() {
        document.getElementById('login-form').addEventListener('submit', (e) => this.handleLogin(e));
        document.getElementById('register-form').addEventListener('submit', (e) => this.handleRegister(e));
        document.getElementById('contact-form').addEventListener('submit', (e) => this.handleContact(e));
        
        document.getElementById('demo-tracking-input').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') this.trackDemo();
        });
        
        document.getElementById('main-tracking-input').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') this.trackMain();
        });

        document.querySelector('.nav-toggle').addEventListener('click', () => this.toggleMobileMenu());
    }

    setupSmoothScroll() {
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    }

    setupNavbarScroll() {
        window.addEventListener('scroll', () => {
            const navbar = document.querySelector('.navbar');
            if (window.scrollY > 100) {
                navbar.style.background = 'rgba(255, 255, 255, 0.95)';
                navbar.style.backdropFilter = 'blur(10px)';
            } else {
                navbar.style.background = 'var(--surface)';
                navbar.style.backdropFilter = 'none';
            }
        });
    }

    initDemoMap() {
        const demoMap = L.map('demo-map').setView([40.7128, -74.0060], 13);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(demoMap);

        L.marker([40.7128, -74.0060]).addTo(demoMap)
            .bindPopup('Package Location')
            .openPopup();
    }

    toggleMobileMenu() {
        const navMenu = document.querySelector('.nav-menu');
        navMenu.style.display = navMenu.style.display === 'flex' ? 'none' : 'flex';
    }

    showLogin() {
        this.closeAllModals();
        document.getElementById('login-modal').classList.remove('hidden');
    }

    showRegister() {
        this.closeAllModals();
        document.getElementById('register-modal').classList.remove('hidden');
    }

    showTracking() {
        document.getElementById('tracking').scrollIntoView({ behavior: 'smooth' });
    }

    closeAllModals() {
        document.querySelectorAll('.modal').forEach(modal => {
            modal.classList.add('hidden');
        });
    }

    async handleLogin(e) {
        e.preventDefault();
        const username = document.getElementById('login-username').value;
        const password = document.getElementById('login-password').value;

        if (!username || !password) {
            this.showMessage('Please enter both username and password', 'error');
            return;
        }

        try {
            const response = await this.apiCall('POST', 'login', { username, password });
            
            if (response.success && response.redirect) {
                sessionStorage.setItem('user', JSON.stringify(response.user));
                this.showMessage('Login successful! Redirecting...', 'success');
                setTimeout(() => {
                    window.location.href = response.redirect;
                }, 1000);
            } else {
                this.showMessage('Login failed. Please try again.', 'error');
            }
        } catch (error) {
            this.showMessage(error.message || 'Login failed. Please check your credentials.', 'error');
        }
    }

    async handleRegister(e) {
        e.preventDefault();
        const formData = {
            full_name: document.getElementById('reg-fullname').value,
            email: document.getElementById('reg-email').value,
            username: document.getElementById('reg-username').value,
            password: document.getElementById('reg-password').value,
            phone: document.getElementById('reg-phone').value,
            role: 'customer'
        };

        if (!formData.full_name || !formData.email || !formData.username || !formData.password) {
            this.showMessage('Please fill in all required fields', 'error');
            return;
        }

        if (formData.password.length < 6) {
            this.showMessage('Password must be at least 6 characters long', 'error');
            return;
        }

        try {
            const response = await this.apiCall('POST', 'users', formData);
            this.showMessage('Account created successfully! Please login.', 'success');
            this.showLogin();
        } catch (error) {
            this.showMessage(error.message || 'Registration failed. Please try again.', 'error');
        }
    }

    async handleContact(e) {
        e.preventDefault();
        this.showMessage('Thank you for your message! We will get back to you soon.', 'success');
        e.target.reset();
    }

    trackDemo() {
        const trackingNumber = document.getElementById('demo-tracking-input').value;
        if (trackingNumber) {
            this.showTrackingResult('demo', trackingNumber);
        } else {
            this.showMessage('Please enter a tracking number', 'error');
        }
    }

    trackMain() {
        const trackingNumber = document.getElementById('main-tracking-input').value;
        if (trackingNumber) {
            this.showTrackingResult('main', trackingNumber);
        } else {
            this.showMessage('Please enter a tracking number', 'error');
        }
    }

    showTrackingResult(type, trackingNumber) {
        const resultDiv = type === 'demo' ? 
            document.getElementById('tracking-result') : 
            document.getElementById('tracking-result-main');

        const status = Math.random() > 0.5 ? 'in_transit' : 'delivered';
        const statusMap = {
            'in_transit': { class: 'in-transit', label: 'In Transit', color: '#f39c12' },
            'delivered': { class: 'delivered', label: 'Delivered', color: '#27ae60' }
        };

        const currentStatus = statusMap[status];

        resultDiv.innerHTML = `
            <div class="tracking-card ${currentStatus.class}">
                <div class="tracking-header">
                    <h4>Tracking: ${trackingNumber}</h4>
                    <span class="status-badge" style="background: ${currentStatus.color}">
                        ${currentStatus.label}
                    </span>
                </div>
                <div class="tracking-timeline">
                    <div class="timeline-item active">
                        <div class="timeline-dot" style="background: ${currentStatus.color}"></div>
                        <div class="timeline-content">
                            <strong>Package ${currentStatus.label.toLowerCase()}</strong>
                            <p>${new Date().toLocaleString()}</p>
                        </div>
                    </div>
                    <div class="timeline-item ${status === 'delivered' ? 'active' : ''}">
                        <div class="timeline-dot" style="background: ${status === 'delivered' ? currentStatus.color : '#e2e8f0'}"></div>
                        <div class="timeline-content">
                            <strong>Out for Delivery</strong>
                            <p>Estimated delivery today</p>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    showMessage(message, type = 'info') {
        const existingMessages = document.querySelectorAll('.custom-message');
        existingMessages.forEach(msg => msg.remove());

        const messageDiv = document.createElement('div');
        messageDiv.className = `custom-message custom-message-${type}`;
        messageDiv.innerHTML = `
            <div class="message-content">
                <span class="message-text">${message}</span>
                <button class="message-close" onclick="this.parentElement.parentElement.remove()">&times;</button>
            </div>
        `;

        if (!document.querySelector('#message-styles')) {
            const styles = document.createElement('style');
            styles.id = 'message-styles';
            styles.textContent = `
                .custom-message {
                    position: fixed;
                    top: 100px;
                    right: 20px;
                    z-index: 10000;
                    min-width: 300px;
                    max-width: 500px;
                    border-radius: 8px;
                    padding: 0;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                    animation: slideIn 0.3s ease-out;
                }
                .custom-message-success {
                    background: #d4edda;
                    border: 1px solid #c3e6cb;
                    color: #155724;
                }
                .custom-message-error {
                    background: #f8d7da;
                    border: 1px solid #f5c6cb;
                    color: #721c24;
                }
                .custom-message-info {
                    background: #d1ecf1;
                    border: 1px solid #bee5eb;
                    color: #0c5460;
                }
                .message-content {
                    padding: 12px 16px;
                    display: flex;
                    justify-content: between;
                    align-items: center;
                }
                .message-text {
                    flex: 1;
                    margin-right: 10px;
                }
                .message-close {
                    background: none;
                    border: none;
                    font-size: 18px;
                    cursor: pointer;
                    color: inherit;
                    opacity: 0.7;
                }
                .message-close:hover {
                    opacity: 1;
                }
                @keyframes slideIn {
                    from { transform: translateX(100%); opacity: 0; }
                    to { transform: translateX(0); opacity: 1; }
                }
            `;
            document.head.appendChild(styles);
        }

        document.body.appendChild(messageDiv);

        setTimeout(() => {
            if (messageDiv.parentElement) {
                messageDiv.remove();
            }
        }, 5000);
    }

    async apiCall(method, action, data = null) {
        const url = `backend/api.php?action=${action}`;
        const options = {
            method: method,
            headers: {
                'Content-Type': 'application/json',
            },
        };

        if (data) {
            options.body = JSON.stringify(data);
        }

        try {
            const response = await fetch(url, options);
            const text = await response.text();
            
            let result;
            try {
                result = JSON.parse(text);
            } catch (e) {
                throw new Error('Server response error. Please try again.');
            }

            if (!response.ok) {
                throw new Error(result.error || 'Request failed. Please try again.');
            }

            return result;
        } catch (error) {
            if (error.name === 'TypeError') {
                throw new Error('Network error. Please check your connection.');
            }
            throw error;
        }
    }
}

function showLogin() {
    landingPage.showLogin();
}

function showRegister() {
    landingPage.showRegister();
}

function showTracking() {
    landingPage.showTracking();
}

function trackDemo() {
    landingPage.trackDemo();
}

function trackMain() {
    landingPage.trackMain();
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.add('hidden');
}

const landingPage = new LandingPage();

window.addEventListener('click', (e) => {
    if (e.target.classList.contains('modal')) {
        e.target.classList.add('hidden');
    }
});