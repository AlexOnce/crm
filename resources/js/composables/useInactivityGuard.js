import { onMounted, onUnmounted, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/useAuthStore';

const IDLE_TIMEOUT_MS = 30 * 60 * 1000; // 30 minutos de inactividad
const ACTIVITY_EVENTS = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'click'];

export function useInactivityGuard() {
    const authStore = useAuthStore();
    const router = useRouter();

    let idleTimer = null;
    let lastReset = 0;

    function clearTimer() {
        if (idleTimer) {
            clearTimeout(idleTimer);
            idleTimer = null;
        }
    }

    async function handleIdleTimeout() {
        clearTimer();
        if (!authStore.isAuthenticated) return;

        await authStore.logout();
        if (router.currentRoute.value.path !== '/login') {
            router.replace({ path: '/login', query: { reason: 'inactivity' } });
        }
    }

    function resetTimer() {
        if (!authStore.isAuthenticated) {
            clearTimer();
            return;
        }

        const now = Date.now();
        // Evitar reiniciar el temporizador más de una vez por segundo
        if (idleTimer && now - lastReset < 1000) {
            return;
        }

        lastReset = now;
        clearTimer();
        idleTimer = setTimeout(handleIdleTimeout, IDLE_TIMEOUT_MS);
    }

    watch(
        () => authStore.isAuthenticated,
        (authenticated) => {
            if (authenticated) {
                lastReset = 0;
                resetTimer();
            } else {
                clearTimer();
            }
        },
        { immediate: true }
    );

    onMounted(() => {
        ACTIVITY_EVENTS.forEach((evt) => {
            window.addEventListener(evt, resetTimer, { passive: true });
        });
        if (authStore.isAuthenticated) {
            resetTimer();
        }
    });

    onUnmounted(() => {
        clearTimer();
        ACTIVITY_EVENTS.forEach((evt) => {
            window.removeEventListener(evt, resetTimer);
        });
    });
}
