import { useState } from 'react';
import { Button, toast, type ButtonProps } from '@pterodactyl/sdk';

export async function copyText(text: string): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        try {
            const area = document.createElement('textarea');
            area.value = text;
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            const ok = document.execCommand('copy');
            area.remove();
            return ok;
        } catch {
            return false;
        }
    }
}

interface Props extends Omit<ButtonProps, 'onClick' | 'children'> {
    text: string;
    label: string;
    copiedLabel: string;
    failedLabel: string;
}

export default function CopyButton({ text, label, copiedLabel, failedLabel, ...rest }: Props) {
    const [done, setDone] = useState(false);

    const click = async () => {
        if (await copyText(text)) {
            toast.success(copiedLabel);
            setDone(true);
            setTimeout(() => setDone(false), 2000);
        } else {
            toast.error(failedLabel);
        }
    };

    return (
        <Button {...rest} onClick={click}>
            {done ? copiedLabel : label}
        </Button>
    );
}
