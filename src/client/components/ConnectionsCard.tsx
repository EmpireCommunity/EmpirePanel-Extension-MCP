import { useMessages } from '../messages';
import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
    Button,
    ContentBox,
    Dialog,
    Empty,
    EmptyDescription,
    EmptyHeader,
    EmptyTitle,
    RowActions,
    Spinner,
    Table,
    httpErrorToHuman,
    toast,
    type TableColumn,
} from '@pterodactyl/sdk';
import { useDates } from '../dates';
import { deleteConnection, getConnections, keys, type Connection } from '../api';

export default function ConnectionsCard() {
    const { t } = useMessages();
    const { ago, abs } = useDates();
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

    // Same column layout as the panel's own API keys / SSH keys lists.
    const columns = useMemo<TableColumn<Connection>[]>(
        () => [
            {
                id: 'client',
                label: t('account.connections.col_agent'),
                cell: (connection) => (
                    <div className={'emcp:min-w-40'}>
                        <p className={'emcp:m-0 emcp:truncate emcp:font-medium'}>{connection.client_name}</p>
                        {connection.last_ip && (
                            <p className={'emcp:m-0 emcp:mt-0.5 emcp:text-xs emcp:text-muted-foreground'}>
                                {t('account.connections.ip', { ip: connection.last_ip })}
                            </p>
                        )}
                    </div>
                ),
            },
            {
                id: 'last_used_at',
                label: t('account.connections.col_last_used'),
                cell: (connection) => {
                    const when = connection.last_used_at ?? connection.created_at;
                    return (
                        <span className={'emcp:whitespace-nowrap emcp:text-xs emcp:text-muted-foreground'} title={abs(when)}>
                            {connection.last_used_at
                                ? ago(connection.last_used_at)
                                : t('account.connections.connected', { when: ago(connection.created_at) })}
                        </span>
                    );
                },
            },
            {
                id: 'actions',
                label: <span className={'emcp:sr-only'}>{t('account.connections.disconnect')}</span>,
                cell: (connection) => (
                    <RowActions>
                        <Button.Danger size={'xsmall'} isSecondary onClick={() => setTarget(connection)}>
                            {t('account.connections.disconnect')}
                        </Button.Danger>
                    </RowActions>
                ),
                headerClassName: 'emcp:text-right',
                cellClassName: 'emcp:text-right',
            },
        ],
        [t, ago, abs]
    );

    return (
        <ContentBox title={t('account.connections.title')} className={'emcp:min-w-0'}>
            {list.isLoading ? (
                <Spinner centered />
            ) : list.isError ? (
                <p className={'emcp:m-0 emcp:text-sm'}>{t('common.loading_failed')}</p>
            ) : (
                <Table
                    rows={list.data ?? []}
                    columns={columns}
                    keyOf={(connection) => String(connection.id)}
                    emptyState={
                        <Empty size={'compact'}>
                            <EmptyHeader>
                                <EmptyTitle>{t('account.connections.title')}</EmptyTitle>
                                <EmptyDescription>{t('account.connections.empty')}</EmptyDescription>
                            </EmptyHeader>
                        </Empty>
                    }
                />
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
        </ContentBox>
    );
}
