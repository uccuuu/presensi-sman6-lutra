import type { ChangeEvent } from 'react';
import { Select } from '@/components/user/form';

type SchoolClass = { id: number; name: string };

/** Pilih semua kelas, satu jenjang, atau satu kelas (pasangan ClassScope di server). */
export function ClassScopeSelect({
    classes,
    value,
    placeholder,
    ...props
}: {
    id: string;
    name?: string;
    classes: SchoolClass[];
    value: string;
    placeholder?: string;
    onChange: (event: ChangeEvent<HTMLSelectElement>) => void;
}) {
    return (
        <Select value={value} {...props}>
            {placeholder && <option value="">{placeholder}</option>}
            <option value="semua">Semua kelas</option>
            <optgroup label="Satu jenjang">
                <option value="jenjang-10">Kelas X</option>
                <option value="jenjang-11">Kelas XI</option>
                <option value="jenjang-12">Kelas XII</option>
            </optgroup>
            <optgroup label="Satu kelas">
                {classes.map((schoolClass) => (
                    <option key={schoolClass.id} value={schoolClass.id}>
                        {schoolClass.name}
                    </option>
                ))}
            </optgroup>
        </Select>
    );
}
