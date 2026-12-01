import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Dialog, Spinner, fromNow, httpErrorToHuman, toast, useExtensionTranslation } from '@pterodactyl/sdk';
import { deleteConnection, getConnections, keys, type Connection } from '../api';

export default function ConnectionsCard() {
    const { t } = useExtensionTranslation('messages');
    const queryClient = useQueryClient();
    const [target, setTarget] = useState<Connection | null>(null);
    const list = useQuery({ queryKey: keys.connections, queryFn: getConnections });

    const remove = useMutation({
        mutationFn: (connection: Connection) => deleteConnection(connection.id),
        onSuccess: () => {
            toast.success(t('account.connections.disconnected'));
            setTarget(null);
            void queryClient.invalidateQueries({ queryKey: keys.connections });
        },
        onError: (error) => toast.error(httpErrorToHuman(error)),
    });

    return (
        <Card title={t('account.connections.title')}>
            {list.isLoading ? (
                <Spinner centered />
            ) : list.isError ? (
                <p className={'emcp:m-0'}>{t('common.loading_failed')}</p>
            ) : !list.data || list.data.length === 0 ? (
                <p className={'emcp:m-0 emcp:text-muted-foreground'}>{t('account.connections.empty')}</p>
            ) : (
                <ul className={'emcp:m-0 emcp:grid emcp:list-none emcp:gap-3 emcp:p-0'}>
                    {list.data.map((connection) => (
                        <li
                            key={connection.id}
                            className={'emcp:flex emcp:flex-wrap emcp:items-center emcp:justify-between emcp:gap-3'}
                        >
                            <div>
                                <div className={'emcp:font-medium'}>{connection.client_name}</div>
                                <div className={'emcp:text-sm emcp:text-muted-foreground'}>
                                    {connection.last_used_at
                                        ? t('account.connections.last_used', { when: fromNow(connection.last_used_at) })
                                        : t('account.connections.connected', { when: fromNow(connection.created_at) })}
                                    {connection.last_ip ? ` · ${t('account.connections.ip', { ip: connection.last_ip })}` : ''}
                                </div>
                            </div>
                            <Button.Danger size={'small'} isSecondary onClick={() => setTarget(connection)}>
                                {t('account.connections.disconnect')}
                            </Button.Danger>
                        </li>
                    ))}
                </ul>
            )}

            <Dialog.Confirm
                open={target !== null}
                onClose={() => setTarget(null)}
                title={t('account.connections.confirm_title')}
                confirm={t('account.connections.disconnect')}
                pending={remove.isPending}
                onConfirmed={() => target && remove.mutate(target)}
            >
                {t('account.connections.confirm_body', { client: target?.client_name ?? '' })}
            </Dialog.Confirm>
        </Card>
    );
}
