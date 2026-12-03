import { router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';
import type { Generation } from '@/types/generations';

interface EchoConnection {
    state: string;
    bind: (event: string, callback: () => void) => void;
    unbind?: (event: string, callback?: () => void) => void;
}

interface EchoInstance {
    private: (channel: string) => {
        listen: (
            event: string,
            callback: (payload: Generation) => void,
        ) => void;
    };
    connector?: { pusher?: { connection?: EchoConnection } };
}

function echo(): EchoInstance | undefined {
    return (window as unknown as { Echo?: EchoInstance }).Echo;
}

/**
 * Listens on the user's private channel and patches a single card. When the
 * socket is unavailable — or before it connects — a ten second partial reload
 * keeps the page honest.
 */
export function useGenerationChannel(
    userId: number | string,
    onUpdate: (generation: Generation) => void,
): { connected: ReturnType<typeof ref<boolean>> } {
    const connected = ref(false);
    let timer: number | undefined;

    function startPolling(): void {
        if (timer !== undefined) {
            return;
        }

        timer = window.setInterval(() => {
            router.reload({ only: ['generations'] });
        }, 10_000);
    }

    function stopPolling(): void {
        if (timer !== undefined) {
            window.clearInterval(timer);
            timer = undefined;
        }
    }

    function markConnected(): void {
        connected.value = true;
        stopPolling();
    }

    onMounted(() => {
        const instance = echo();

        if (!instance) {
            startPolling();

            return;
        }

        instance
            .private(`user.${userId}`)
            .listen('.generation.updated', (payload: Generation) => {
                markConnected();
                onUpdate(payload);
            });

        const connection = instance.connector?.pusher?.connection;

        connection?.bind('connected', markConnected);
        connection?.bind('disconnected', () => {
            connected.value = false;
            startPolling();
        });

        startPolling();
    });

    onUnmounted(() => {
        stopPolling();
        echo()?.connector?.pusher?.connection?.unbind?.('disconnected');
    });

    return { connected };
}
