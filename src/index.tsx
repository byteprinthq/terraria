import './styles.css';
import { definePterodactylExtension, http } from '@pterodactyl/sdk';
import { useSuspenseQuery } from '@tanstack/react-query';
import { hereQuery } from './here';
import { useOpen, useSaid } from './plans';
import { named } from './named';

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('main', named(() => import('./Page')), {
            visible: function useVisible({ server }) {
                const open = useOpen('terraria', server);
                const uuid = server?.attributes.uuid;
                const said = useSaid<{ fits: boolean }>('terraria', uuid);
                // Only the panel knows which eggs the owner chose. Mostly it has said so with the server; if not it is asked, and this entry and page wait.
                const { data } = useSuspenseQuery(
                    hereQuery(open && !said ? uuid : undefined, async () => (await http.get<{ fits: boolean }>(`/api/client/servers/${uuid}/extensions/terraria/here`)).data)
                );
                return open && (said ?? data).fits;
            },
        });
    },
});
