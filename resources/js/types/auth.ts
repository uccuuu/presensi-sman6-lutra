export type User = {
    id: number;
    name: string;
    username: string;
    email: string | null;
    avatar: string | null;
};

export type Auth = {
    user: User;
    roles: string[];
    gender: 'L' | 'P' | null;
};
