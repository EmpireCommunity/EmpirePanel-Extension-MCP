import { useMessages } from '../messages';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Dialog, Input, Spinner, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { useDates } from '../dates';
import { deleteAdminConnection, getAdminConnections, type AdminConnection } from '../api';

export default function AdminConnections() {
    const { t } = useMessages();
    const { ago, abs } = useDates();
    const queryClient = useQueryClient();
    const [page, setPage] = useState(1);
    const [filter, setFilter] = useState('');
    const [target, setTarget] = useState<AdminConnection | null>(null);
    const list = useQuery({
        queryKey: ['empire-mcp', 'admin', 'connections', page, filter],
        queryFn: () => getAdminConnections(page, filter.trim()),
    });

    const remove = useMutation({
        mutationFn: (c: AdminConnection) => deleteAdminConnection(c.id),
        onSuccess: () => {
            toast.success(t('admin.connections.revoked'));
            setTarget(null);
            void queryClient.invalidateQueries({ queryKey: ['empire-mcp', 'admin', 'connections'] });
        },
        onError: (error) => toast.error(httpErrorToHuman(error)),
    });

    const rows = list.data?.data ?? [];
    const last = list.data?.meta?.last_page ?? 1;
    const userOf = (c: AdminConnection) => c.user.username || c.user.email;

    return (
        <Card title={t('admin.connections.title')}>
            <div className={'emcp:grid emcp:gap-3'}>
                <Input
                    value={filter}
                    placeholder={t('admin.connections.filter')}
                    aria-label={t('admin.connections.filter')}
                    onChange={(e) => {
                        setFilter(e.target.value);
                        setPage(1);
                    }}
                />
                {list.isLoading ? (
                    <Spinner centered />
                ) : list.isError ? (
                    <p className={'emcp:m-0 emcp:text-sm'}>{t('common.loading_failed')}</p>
                ) : rows.length === 0 ? (
                    <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('admin.connections.empty')}</p>
                ) : (
                    <div className={'emcp:overflow-x-auto'}>
                        <table className={'emcp:w-full emcp:text-left emcp:text-sm'}>
                            <thead>
                                <tr className={'emcp:text-muted-foreground'}>
                                    <th className={'emcp:pb-2'}>{t('admin.connections.user')}</th>
                                    <th className={'emcp:pb-2'}>{t('admin.connections.client')}</th>
                                    <th className={'emcp:pb-2'}>{t('admin.connections.created')}</th>
                                    <th className={'emcp:pb-2'}>{t('admin.connections.last_used')}</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((c) => (
                                    <tr key={c.id} className={'emcp:border-t emcp:border-border'}>
                                        <td className={'emcp:py-2'}>{userOf(c)}</td>
                                        <td>{c.client_name}</td>
                                        <td title={abs(c.created_at)}>{ago(c.created_at)}</td>
                                        <td title={c.last_used_at ? abs(c.last_used_at) : undefined}>{c.last_used_at ? ago(c.last_used_at) : t('common.never')}</td>
                                        <td className={'emcp:text-right'}>
                                            <Button.Danger size={'xsmall'} isSecondary onClick={() => setTarget(c)}>
                                                {t('admin.connections.revoke')}
                                            </Button.Danger>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {last > 1 && (
                    <div className={'emcp:flex emcp:justify-end emcp:gap-2'}>
                        <Button isSecondary disabled={page <= 1} onClick={() => setPage(page - 1)}>
                            {t('common.previous')}
                        </Button>
                        <Button isSecondary disabled={page >= last} onClick={() => setPage(page + 1)}>
                            {t('common.next')}
                        </Button>
                    </div>
                )}
            </div>

            <Dialog.Confirm
                open={target !== null}
                onClose={() => setTarget(null)}
                title={t('admin.connections.confirm_title')}
                confirm={t('admin.connections.revoke')}
                pending={remove.isPending}
                onConfirmed={() => target && remove.mutate(target)}
            >
                {t('admin.connections.confirm_body', { client: target?.client_name ?? '', user: target ? userOf(target) : '' })}
            </Dialog.Confirm>
        </Card>
    );
}
