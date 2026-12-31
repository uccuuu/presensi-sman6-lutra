import { Select } from '@/components/user/form';
import { longDate } from '@/components/user/ui';

/** Satu kelas yang ditinggal guru pada satu tanggal izinnya. */
export type ClassLeft = {
    date: string;
    school_class_id: number;
    class: string;
    subject: string;
    periods: number[];
    teacher_id?: number | null;
};
export type TeacherOption = { id: number; name: string };
/** "tanggal|id kelas" => id guru pengganti. */
export type Substitutes = Record<string, number | null>;

const keyOf = (row: { date: string; school_class_id: number }) =>
    `${row.date}|${row.school_class_id}`;

export function initialSubstitutes(
    rows: Pick<ClassLeft, 'date' | 'school_class_id' | 'teacher_id'>[],
): Substitutes {
    return Object.fromEntries(
        rows.map((row) => [keyOf(row), row.teacher_id ?? null]),
    );
}

/** Isi permintaan ke server: hanya kelas yang tampil dan sudah dipilih penggantinya. */
export function substitutePayload(rows: ClassLeft[], value: Substitutes) {
    return rows.flatMap((row) => {
        const teacherId = value[keyOf(row)];

        return teacherId
            ? [
                  {
                      date: row.date,
                      school_class_id: row.school_class_id,
                      teacher_id: teacherId,
                  },
              ]
            : [];
    });
}

/** Pilih guru pengganti untuk tiap kelas yang ditinggal, dikelompokkan per tanggal. Semuanya opsional. */
export function SubstituteFields({
    idPrefix,
    rows,
    teachers,
    value,
    onChange,
}: {
    idPrefix: string;
    rows: ClassLeft[];
    teachers: TeacherOption[];
    value: Substitutes;
    onChange: (value: Substitutes) => void;
}) {
    const dates = [...new Set(rows.map((row) => row.date))];

    return (
        <div className="flex flex-col gap-4">
            {dates.map((date) => (
                <div key={date} className="grid gap-2">
                    <p className="text-label-md">{longDate(date)}</p>
                    {rows
                        .filter((row) => row.date === date)
                        .map((row) => {
                            const key = keyOf(row);
                            const id = `${idPrefix}-${key}`;

                            return (
                                <div
                                    key={key}
                                    className="grid gap-2 rounded-md border border-border p-3 min-[480px]:grid-cols-2 min-[480px]:items-center"
                                >
                                    <label htmlFor={id} className="min-w-0">
                                        <span className="block text-label-lg">
                                            {row.class}
                                            {row.subject && ` · ${row.subject}`}
                                        </span>
                                        <span className="block text-sm font-medium text-muted-foreground">
                                            Jam ke-{row.periods.join(', ')}
                                        </span>
                                    </label>
                                    <Select
                                        id={id}
                                        value={value[key] ?? ''}
                                        onChange={(event) =>
                                            onChange({
                                                ...value,
                                                [key]:
                                                    Number(
                                                        event.target.value,
                                                    ) || null,
                                            })
                                        }
                                    >
                                        <option value="">
                                            Tanpa pengganti
                                        </option>
                                        {teachers.map((teacher) => (
                                            <option
                                                key={teacher.id}
                                                value={teacher.id}
                                            >
                                                {teacher.name}
                                            </option>
                                        ))}
                                    </Select>
                                </div>
                            );
                        })}
                </div>
            ))}
        </div>
    );
}
