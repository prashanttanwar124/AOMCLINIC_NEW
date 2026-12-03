import { nextTick, onBeforeUnmount, onMounted, ref  } from 'vue';
import type {Ref} from 'vue';

export function useAdminHeaderTeleport(): Ref<boolean> {
    const canTeleport = ref(false);
    let active = true;

    onMounted(async () => {
        await nextTick();

        if (active) {
            canTeleport.value = Boolean(
                document.getElementById('admin-header-actions'),
            );
        }
    });

    onBeforeUnmount(() => {
        active = false;
        canTeleport.value = false;
    });

    return canTeleport;
}
