import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormActions } from '@/components/panel/ui';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

/**
 * Dialog impor satu berkas Excel lewat formulir Inertia (jadwal, kelas). Galat dari server berupa baris-baris
 * dipisah baris baru di errors.file; satu galat berarti tidak ada yang disimpan.
 */
export function FileImportDialog({
    open,
    onClose,
    title,
    description,
    templateUrl,
    templateLabel,
    form,
    fileLabel,
    accept,
    hint,
    children,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    description: ReactNode;
    templateUrl: string;
    templateLabel: string;
    form: { action: string; method: 'post' };
    fileLabel: string;
    accept: string;
    hint: string;
    /** Isian tambahan di formulir; menerima galat dari server. */
    children?: (errors: Partial<Record<string, string>>) => ReactNode;
}) {
    const [fileName, setFileName] = useState('');
    const close = () => {
        setFileName('');
        onClose();
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && close()}>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>
                <Button asChild variant="outline" className="self-start">
                    <a href={templateUrl}>
                        <Icon name="download" />
                        {templateLabel}
                    </a>
                </Button>
                <Form
                    {...form}
                    options={{ preserveScroll: true, preserveState: true }}
                    onSuccess={close}
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <label
                                className={cn(
                                    'flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed px-4 py-4 text-center focus-within:ring-2 focus-within:ring-ring',
                                    fileName
                                        ? 'border-primary bg-accent'
                                        : 'border-input bg-background hover:border-primary',
                                )}
                            >
                                <Icon
                                    name="upload_file"
                                    className="text-3xl text-primary"
                                />
                                <span className="text-label-lg break-all text-primary">
                                    {fileName || fileLabel}
                                </span>
                                <span className="text-sm font-medium text-muted-foreground">
                                    {hint}
                                </span>
                                <input
                                    name="file"
                                    type="file"
                                    accept={accept}
                                    required
                                    className="sr-only"
                                    onChange={(event) =>
                                        setFileName(
                                            event.target.files?.[0]?.name ?? '',
                                        )
                                    }
                                />
                            </label>
                            {children?.(errors)}
                            {errors.file && (
                                <div
                                    role="alert"
                                    className="max-h-48 overflow-y-auto rounded-md bg-status-pelanggaran p-3 text-sm font-medium text-on-status-pelanggaran"
                                >
                                    <p className="text-label-md">
                                        Tidak ada yang disimpan:
                                    </p>
                                    <ul className="mt-1 list-disc pl-5">
                                        {errors.file.split('\n').map((line) => (
                                            <li key={line}>{line}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                            <FormActions
                                processing={processing}
                                onCancel={close}
                                label="Impor"
                            />
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
