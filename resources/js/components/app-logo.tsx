import { usePage } from '@inertiajs/react';

import { SchoolLogo } from '@/components/school-logo';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            <SchoolLogo className="h-8 w-auto shrink-0" />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
            </div>
        </>
    );
}
