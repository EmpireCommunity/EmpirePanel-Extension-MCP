import { useMessages } from '../messages';
import { useState, type ReactNode } from 'react';
import { Button, ContentBox, Dialog, Code, Label, cn } from '@pterodactyl/sdk';
import type { McpState } from '../api';
import { CLIENT_IDS, clientInfo, type ClientId } from '../clients';
import CopyButton from './CopyButton';

const keyOf = (id: ClientId) => id.replace('-', '_');

/** Same look as the code block of the panel's own "Your API key" dialog. */
function Snippet({ text, className }: { text: string; className?: string }) {
    return (
        <pre
            className={cn(
                'emcp:m-0 emcp:overflow-x-auto emcp:rounded-sm emcp:bg-muted emcp:px-4 emcp:py-2 emcp:font-mono emcp:text-sm emcp:whitespace-pre-wrap emcp:break-all',
                className
            )}
        >
            <code className={'emcp:font-mono'}>{text}</code>
        </pre>
    );
}

/** A labelled value with its copy button. */
function CopyField({
    label,
    children,
    copy,
    text,
}: {
    label?: string;
    children: ReactNode;
    copy: { label: string; copiedLabel: string; failedLabel: string };
    text: string;
}) {
    return (
        <div>
            {label && <Label>{label}</Label>}
            {children}
            <div className={'emcp:mt-2'}>
                <CopyButton {...copy} isSecondary text={text} />
            </div>
        </div>
    );
}

export default function ConnectCard({ state }: { state: McpState }) {
    const { t } = useMessages();
    const [client, setClient] = useState<ClientId>('claude-code');
    const [advanced, setAdvanced] = useState(false);
    const name = state.admin.server_name;
    const url = state.mcp_url;
    const info = clientInfo(client, name, url);
    const copy = {
        label: t('common.copy'),
        copiedLabel: t('common.copied'),
        failedLabel: t('common.copy_failed'),
    };

    return (
        <ContentBox title={t('account.connect.title')} className={'emcp:min-w-0'}>
            <div className={'emcp:grid emcp:gap-4'}>
                <p className={'emcp:m-0 emcp:text-sm'}>{t('account.connect.intro')}</p>
                <div>
                    <CopyButton
                        text={state.prompt}
                        label={t('account.connect.copy_prompt')}
                        copiedLabel={t('account.connect.prompt_copied')}
                        failedLabel={t('common.copy_failed')}
                    />
                </div>

                <hr className={'emcp:m-0 emcp:border-border'} />
                <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('account.connect.or_manual')}</p>

                <div className={'emcp:flex emcp:flex-wrap emcp:gap-2'} role={'tablist'}>
                    {CLIENT_IDS.map((id) => (
                        <Button
                            key={id}
                            role={'tab'}
                            aria-selected={id === client}
                            isSecondary={id !== client}
                            color={id === client ? 'primary' : 'grey'}
                            onClick={() => setClient(id)}
                        >
                            {t(`account.clients.${keyOf(id)}.name`)}
                        </Button>
                    ))}
                </div>

                <div className={'emcp:grid emcp:gap-4'} role={'tabpanel'}>
                    <p className={'emcp:m-0 emcp:text-sm'}>{t(`account.clients.${keyOf(client)}.help`)}</p>

                    {client === 'claude-desktop' || client === 'other' ? (
                        <>
                            {client === 'other' && (
                                <CopyField label={t('account.connect.server_name')} copy={copy} text={name}>
                                    <Snippet text={name} />
                                </CopyField>
                            )}
                            <CopyField
                                label={
                                    client === 'other'
                                        ? t('account.connect.http_url')
                                        : t('account.clients.claude_desktop.url_label')
                                }
                                copy={copy}
                                text={url}
                            >
                                <Snippet text={url} />
                            </CopyField>
                            {client === 'other' && state.admin.accept_api_keys && (
                                <p className={'input-help'}>{t('account.connect.api_keys_note')}</p>
                            )}
                        </>
                    ) : (
                        info.snippet && (
                            <CopyField copy={copy} text={info.snippet}>
                                {info.file && (
                                    <p className={'input-help emcp:mb-2'}>
                                        {t('account.connect.file_label', { file: info.file })}
                                    </p>
                                )}
                                <Snippet text={info.snippet} />
                            </CopyField>
                        )
                    )}

                    {client === 'codex' && (
                        <CopyField label={t('account.clients.codex.login_label')} copy={copy} text={`codex mcp login ${name}`}>
                            <Snippet text={`codex mcp login ${name}`} />
                        </CopyField>
                    )}
                </div>

                <div>
                    <Button.Text onClick={() => setAdvanced(true)}>{t('account.connect.advanced')}</Button.Text>
                </div>
            </div>

            <Dialog
                open={advanced}
                onClose={() => setAdvanced(false)}
                title={t('account.connect.advanced_title')}
                description={t('account.connect.advanced_intro')}
            >
                <div className={'emcp:grid emcp:gap-4'}>
                    <CopyField label={t('account.connect.server_name')} copy={copy} text={name}>
                        <Code>{name}</Code>
                    </CopyField>
                    <CopyField label={t('account.connect.http_url')} copy={copy} text={url}>
                        <Code>{url}</Code>
                    </CopyField>
                    <p className={'input-help'}>{t('account.connect.transport')}</p>
                </div>
                <Dialog.Footer>
                    <Button.Text onClick={() => setAdvanced(false)}>{t('common.close')}</Button.Text>
                </Dialog.Footer>
            </Dialog>
        </ContentBox>
    );
}
