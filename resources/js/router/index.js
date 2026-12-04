import { createRouter, createWebHistory } from 'vue-router';
import AgentDashboard from '@/views/AgentDashboard.vue';
import AdminDashboard from '@/views/AdminDashboard.vue';
import LoginView from '@/views/LoginView.vue';
import { useAuthStore } from '@/stores/useAuthStore';

const routes = [
    {
        path: '/',
        name: 'agent-dashboard',
        component: AgentDashboard,
        meta: { requiresAuth: true },
    },
    {
        path: '/admin',
        name: 'admin-dashboard',
        component: AdminDashboard,
        meta: { requiresAuth: true, requiresAdminOrBroadcast: true },
    },
    {
        path: '/login',
        name: 'login',
        component: LoginView,
    },
    {
        path: '/:pathMatch(.*)*',
        redirect: '/',
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach(async (to, from, next) => {
    const authStore = useAuthStore();
    const token = authStore.token || localStorage.getItem('agent_token');

    if (to.meta.requiresAuth && !token) {
        return next('/login');
    }

    // Revalidar identidad y rol real contra el servidor (/api/auth/me)
    // Impide manipulación de localStorage y aplica cambios de rol en tiempo real
    if (token && (!authStore.sessionVerified || to.meta.requiresAdminOrBroadcast)) {
        const isValid = await authStore.fetchMe(!!to.meta.requiresAdminOrBroadcast);
        if (!isValid) {
            return next('/login');
        }
    }

    const role = authStore.user?.role;
    const isAdmin = role === 'admin';
    const canAccessBroadcasts = ['admin', 'supervisor'].includes(role);

    if (to.name === 'login' && authStore.token) {
        return next(isAdmin ? '/admin' : '/');
    }

    if (to.meta.requiresAdminOrBroadcast && !canAccessBroadcasts) {
        return next('/');
    }

    next();
});

export default router;
