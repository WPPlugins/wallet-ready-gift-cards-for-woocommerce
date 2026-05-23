
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.querySelector(".wallregi_panel_sidebar");
    if (!sidebar) return;
    
    const menuItems = sidebar.querySelectorAll(".menu-item");
    const collapseBtn = sidebar.querySelector(".collapse-item .item-link");
    
    // Get current tab from URL
    const urlParams = new URLSearchParams(window.location.search);
    let currentTab = urlParams.get('tab');
    if (!currentTab || currentTab === '') {
        currentTab = 'wallregi_dashboard';
    }

    // Restore sidebar collapsed state
    if (localStorage.getItem("sidebarCollapsed") === "true") {
        sidebar.classList.add("collapsed");
        if (collapseBtn) {
            const icon = collapseBtn.querySelector('.dashicons');
            if (icon) icon.style.transform = "rotate(180deg)";
        }
    }

    // Set active states based on URL parameter
    function wallregiSetActiveStates() {
        // Clear all active states
        menuItems.forEach(item => {
            item.classList.remove('active-item');
            const submenu = item.querySelector('.wallregi_panel_submenu');
            if (submenu) {
                submenu.style.maxHeight = "0px";
                submenu.classList.remove('open');
                submenu.querySelectorAll('.submenu-item').forEach(subItem => {
                    subItem.classList.remove('active-submenu-item');
                });
            }
        });

        // Set active item based on current tab
        let activeItemFound = false;
        
        // First check top-level items
        menuItems.forEach(item => {
            if (item.dataset.tab === currentTab) {
                item.classList.add('active-item');
                activeItemFound = true;
            }
        });

        // Then check submenu items if not found in top-level
        if (!activeItemFound) {
            menuItems.forEach(item => {
                const submenu = item.querySelector('.wallregi_panel_submenu');
                if (submenu) {
                    const submenuItems = submenu.querySelectorAll('.submenu-item');
                    submenuItems.forEach(subItem => {
                        const link = subItem.querySelector('.item-link');
                        if (link && link.dataset.tab === currentTab) {
                            item.classList.add('active-item');
                            submenu.style.maxHeight = submenu.scrollHeight + "px";
                            submenu.classList.add('open');
                            subItem.classList.add('active-submenu-item');
                            activeItemFound = true;
                        }
                    });
                }
            });
        }

        // If still no active item found, default to dashboard
        if (!activeItemFound) {
            currentTab = 'wallregi_dashboard';
            const dashboardItem = document.querySelector('.menu-item[data-tab="wallregi_dashboard"]');
            if (dashboardItem) {
                dashboardItem.classList.add('active-item');
            }
        }
    }

    // Set initial active states
    wallregiSetActiveStates();

    // Handle menu clicks
    menuItems.forEach(menuItem => {
        const menuLink = menuItem.querySelector('.item-link');
        const submenu = menuItem.querySelector('.wallregi_panel_submenu');
        
        menuLink.addEventListener('click', function(e) {
            // If it's the main Gift Cards menu item (dashboard)
            if (this.getAttribute('href').includes('tab=wallregi_dashboard')) {
                currentTab = 'wallregi_dashboard';
                wallregiSetActiveStates();
                return true; // Allow normal navigation
            }
            
            // Handle submenu toggle
            if (submenu) {
                e.preventDefault();
                
                // Close other open submenus
                document.querySelectorAll('.wallregi_panel_submenu').forEach(sm => {
                    if (sm !== submenu) {
                        sm.style.maxHeight = "0px";
                        sm.classList.remove('open');
                    }
                });
                
                // Toggle current submenu
                const isOpen = submenu.classList.contains('open');
                submenu.style.maxHeight = isOpen ? "0px" : submenu.scrollHeight + "px";
                submenu.classList.toggle('open');
                
                return false;
            }
            
            return true;
        });

        // Handle submenu item clicks
        if (submenu) {
            const submenuLinks = submenu.querySelectorAll('.item-link');
            submenuLinks.forEach(link => {
                link.addEventListener('click', function() {
                    currentTab = this.dataset.tab;
                    wallregiSetActiveStates();
                    return true; // Allow normal navigation
                });
            });
        }
    });

    // Handle sidebar collapse
    if (collapseBtn) {
        collapseBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const icon = this.querySelector('.dashicons');
            sidebar.classList.toggle('collapsed');
            if (icon) {
                icon.style.transform = sidebar.classList.contains('collapsed') ? 
                    'rotate(180deg)' : 'rotate(0deg)';
            }
            localStorage.setItem("sidebarCollapsed", sidebar.classList.contains('collapsed'));
        });
    }
});