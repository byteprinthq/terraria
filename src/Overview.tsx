import { Alert, Button, Card, toast, useServerPermission } from '@pterodactyl/sdk';
import { createElement } from 'react';
import { useApi, useChange, useRead, type Online, type Overview as Data } from './api';
import type { Go } from './Page';
import { Dot, Name, Pending, Quiet } from './ui';
import { exactly, listed, useWords } from './words';

export const useOnline = (enabled: boolean) => useRead<Online>('online', 'online', { every: enabled ? 30_000 : false, enabled });

export function Overview({ go }: { go: Go }) {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const start = useServerPermission('control.start');
    const stop = useServerPermission('control.stop');
    const act = useServerPermission('ext.terraria.act');
    const query = useRead<Data>('overview', 'overview', { every: 15_000 });
    const data = query.data;
    const running = data?.state === 'running';
    const online = useOnline(!!data?.asks && running);
    const power = useChange<unknown, 'start' | 'stop' | 'kill'>(null, (api, signal) => api.power(signal), () => setTimeout(() => query.refetch(), 1500));
    const save = useChange<unknown>(null, (api) => api.send('post', 'acts', { act: 'save' }), () => toast.success(t('overview.saved')));

    if (!data) return <Pending error={query.error} again={() => query.refetch()} />;
    const { world, plan, change } = data;
    const stuck = data.problems.some((one) => one.id === 'stuck');
    const count = online.data?.count;

    return (
        <div className='terrx-stack'>
            {change && (
                <Alert type={change.state === 'halted' ? 'warning' : 'info'} title={t(change.state === 'halted' ? 'version.halted' : 'version.working', { version: change.version })}>
                    <Button isSecondary color='grey' className='terrx-text' onClick={() => go('version')}>{t('overview.look')}</Button>
                </Alert>
            )}
            {plan.at !== null && (
                <Alert type='info' title={t(plan.what === 'save' ? 'more.next_save' : 'more.next_restart', { time: exactly(new Date(plan.at * 1000).toISOString(), locale) })}>
                    <Button isSecondary color='grey' className='terrx-text' onClick={() => go('more')}>{t('overview.look')}</Button>
                </Alert>
            )}
            <dl className='terrx-facts'>
                <div>
                    <dt>{t('overview.server')}</dt>
                    <dd>
                        <Dot tone={running ? 'good' : data.state === 'offline' ? 'off' : 'warn'} />
                        {t(`state.${data.state}`)}
                    </dd>
                    <Quiet>{t(`kind.${data.kind}`)} {data.version && <bdi dir='ltr'>{data.version}</bdi>}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.players')}</dt>
                    <dd>{!running ? '0' : count === null || count === undefined ? t(online.isFetching ? 'overview.asking' : 'overview.unknown') : data.most ? t('overview.of', { count, most: data.most }) : count}</dd>
                    <Quiet>{!data.asks ? t('overview.no_console') : online.data?.players.length ? <Name>{listed(online.data.players.slice(0, 8).map((one) => one.name), locale)}</Name> : t(running ? 'overview.nobody' : 'overview.off')}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.world')}</dt>
                    <dd><Name>{world?.name || data.file || t('overview.unknown')}</Name></dd>
                    {world && <Quiet>{listed([t(`mode.${world.mode}`), t(`evil.${world.evil}`), ...(world.hard ? [t('overview.hard')] : [])], locale)}</Quiet>}
                </div>
                <div>
                    <dt>{t('overview.time')}</dt>
                    <dd>{world ? <bdi dir='ltr'>{world.clock}</bdi> : t('overview.unknown')}</dd>
                    <Quiet>{world?.events.length ? listed(world.events.map((one) => t(`event.${one}`)), locale) : t('overview.at_save')}</Quiet>
                </div>
            </dl>

            {/* Of the extension Insights. Without it, or without the right to see it, this is an empty element. */}
            {data.day && createElement('insights-figures', { server: api.uuid, show: 'people processor memory network', day: JSON.stringify(data.day) })}

            <Card title={t('overview.now')}>
                {!data.reads ? (
                    <Quiet>{t('overview.no_files')}</Quiet>
                ) : data.problems.length === 0 && !data.newer ? (
                    <p><Dot tone='good' />{t('overview.fine')}</p>
                ) : (
                    <ul className='terrx-rows'>
                        {data.problems.map((one) => (
                            <li key={`${one.id}${one.about.name ?? ''}`} className='terrx-row'>
                                <Dot tone={one.bad ? 'bad' : 'warn'} />
                                <div className='terrx-grow'>{t(`problem.${one.id}`, one.about)}</div>
                                {one.part && <Button isSecondary color='grey' className='terrx-text' onClick={() => go(one.part!)}>{t('overview.look')}</Button>}
                            </li>
                        ))}
                        {data.newer && (
                            <li className='terrx-row'>
                                <Dot tone='off' />
                                <div className='terrx-grow'>{t('overview.newer', { version: data.newer })}</div>
                                <Button isSecondary color='grey' className='terrx-text' onClick={() => go('version')}>{t('overview.look')}</Button>
                            </li>
                        )}
                    </ul>
                )}
            </Card>

            <Card title={t('overview.quick')}>
                <div className='terrx-row'>
                    {data.state === 'offline' && start && <Button isLoading={power.isPending} disabled={change?.state === 'running'} onClick={() => power.mutate('start')}>{t('overview.start')}</Button>}
                    {running && stop && <Button isSecondary color='grey' className='terrx-text' isLoading={power.isPending} onClick={() => power.mutate('stop')}>{t('overview.stop')}</Button>}
                    {/* A world that cannot be loaded leaves the server neither on nor off: only this ends it. */}
                    {stuck && stop && <Button color='red' isLoading={power.isPending} onClick={() => power.mutate('kill')}>{t('overview.kill')}</Button>}
                    {running && act && data.asks && <Button isSecondary color='grey' className='terrx-text' isLoading={save.isPending} onClick={() => save.mutate()}>{t('overview.save')}</Button>}
                    {running && data.asks && <Button isSecondary color='grey' className='terrx-text' isLoading={online.isFetching} onClick={() => api.client.invalidateQueries({ queryKey: api.key('online') })}>{t('overview.who')}</Button>}
                </div>
                {!!(power.error ?? save.error) && <p role='alert' className='terrx-wrong'>{problem(power.error ?? save.error)}</p>}
            </Card>

            {world && world.beaten.length > 0 && (
                <Card title={t('overview.beaten')}>
                    <p>{listed(world.beaten.map((one) => t(`boss.${one}`)), locale)}</p>
                </Card>
            )}
        </div>
    );
}
