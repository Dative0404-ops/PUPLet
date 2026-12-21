import { useState } from "react";
import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Ban, RotateCcw, Users as UsersIcon } from "lucide-react";
import { useAuth } from "@/auth/auth-context";
import type { Role } from "@/auth/auth-context";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/empty-state";
import { FormAlert } from "@/components/ui/form";
import { PageHeader } from "@/components/ui/page-header";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import { toast } from "@/components/ui/toast";
import { ApiError, apiFetch, jsonRequest } from "@/lib/api";

type AdminUser = {
  id: number;
  name: string;
  email: string;
  role: Role;
  email_verified_at: string | null;
  suspended_at: string | null;
  created_at: string;
};

/** Laravel's paginated resource collection. */
type Paginated<T> = {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
};

const ROLE_LABEL: Record<Role, string> = { student: "Student", admin: "Admin" };

function roleLabel(value: Role): string {
  return ROLE_LABEL[value] ?? "Student";
}

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return "You cannot make that change to your own account.";
    if (error.status === 429) return "Too many requests. Please wait a moment and try again.";
    return error.message;
  }
  return "Something went wrong. Please try again.";
}

/**
 * Admin user management: who exists, what they can do, and whether they can get in.
 *
 * `role` and `suspended_at` are privilege fields — the API refuses to mass assign
 * them, so each one has its own endpoint and they are written through the model's
 * own methods (`UserService` → `changeRole()` / `suspend()` / `unsuspend()`).
 * `UserPolicy` also refuses every one of these on the admin's own account, so the
 * row for the signed-in admin is rendered read-only rather than left to fail.
 */
function UsersPage() {
  const { user } = useAuth();
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [banner, setBanner] = useState<string | null>(null);

  const usersQuery = useQuery({
    queryKey: ["admin", "users", page],
    queryFn: () => apiFetch<Paginated<AdminUser>>(`/admin/users?page=${page}`),
    placeholderData: keepPreviousData,
  });

  const settle = (message: string) => {
    setBanner(null);
    void queryClient.invalidateQueries({ queryKey: ["admin", "users"] });
    toast.success(message);
  };

  const changeRole = useMutation({
    mutationFn: (variables: { id: number; role: Role }) =>
      jsonRequest<{ data: AdminUser }>(`/admin/users/${variables.id}/role`, "PATCH", {
        role: variables.role,
      }),
    onSuccess: () => settle("Role updated."),
    onError: (error) => setBanner(errorMessage(error)),
  });

  const suspend = useMutation({
    mutationFn: (id: number) => jsonRequest<{ data: AdminUser }>(`/admin/users/${id}/suspend`, "POST"),
    onSuccess: () => settle("Account suspended."),
    onError: (error) => setBanner(errorMessage(error)),
  });

  const unsuspend = useMutation({
    mutationFn: (id: number) =>
      jsonRequest<{ data: AdminUser }>(`/admin/users/${id}/suspend`, "DELETE"),
    onSuccess: () => settle("Account reinstated."),
    onError: (error) => setBanner(errorMessage(error)),
  });

  const users = usersQuery.data?.data ?? [];
  const meta = usersQuery.data?.meta;
  const busy = changeRole.isPending || suspend.isPending || unsuspend.isPending;

  return (
    <div className="space-y-6">
      <PageHeader
        title="Users"
        description="Reviewers and administrators, their roles and their account status."
        breadcrumbs={[{ label: "Dashboard", to: "/admin" }, { label: "Users" }]}
      />

      {banner && <FormAlert>{banner}</FormAlert>}

      {usersQuery.isError && <FormAlert>{errorMessage(usersQuery.error)}</FormAlert>}

      <div className="overflow-hidden rounded-xl border border-border bg-surface">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Name</TableHead>
              <TableHead>Role</TableHead>
              <TableHead>Status</TableHead>
              <TableHead className="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {usersQuery.isPending &&
              Array.from({ length: 5 }, (_, index) => (
                <TableRow key={index}>
                  <TableCell colSpan={4}>
                    <Skeleton className="h-5 w-full" />
                  </TableCell>
                </TableRow>
              ))}

            {users.map((row) => {
              const isSelf = row.id === user?.id;

              return (
                <TableRow key={row.id}>
                  <TableCell>
                    <span className="flex flex-col">
                      <span className="font-medium">{row.name}</span>
                      <span className="text-xs text-muted-foreground">{row.email}</span>
                    </span>
                  </TableCell>

                  <TableCell>
                    <Select
                      value={row.role}
                      disabled={isSelf || busy}
                      onValueChange={(next) =>
                        changeRole.mutate({ id: row.id, role: next as Role })
                      }
                    >
                      <SelectTrigger
                        aria-label={`Role for ${row.name}`}
                        className="w-[7.5rem]"
                        title={isSelf ? "You cannot change your own role." : undefined}
                      >
                        <SelectValue>{(value: Role) => roleLabel(value)}</SelectValue>
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="student">Student</SelectItem>
                        <SelectItem value="admin">Admin</SelectItem>
                      </SelectContent>
                    </Select>
                  </TableCell>

                  <TableCell>
                    {row.suspended_at ? (
                      <Badge variant="danger">Suspended</Badge>
                    ) : row.email_verified_at ? (
                      <Badge variant="success">Active</Badge>
                    ) : (
                      <Badge variant="warning">Unverified</Badge>
                    )}
                  </TableCell>

                  <TableCell className="text-right">
                    {row.suspended_at ? (
                      <Button
                        variant="outline"
                        size="xs"
                        disabled={isSelf || busy}
                        title={isSelf ? "You cannot suspend your own account." : undefined}
                        onClick={() => unsuspend.mutate(row.id)}
                      >
                        <RotateCcw aria-hidden="true" />
                        Reinstate
                      </Button>
                    ) : (
                      <Button
                        variant="destructive"
                        size="xs"
                        disabled={isSelf || busy}
                        title={isSelf ? "You cannot suspend your own account." : undefined}
                        onClick={() => suspend.mutate(row.id)}
                      >
                        <Ban aria-hidden="true" />
                        Suspend
                      </Button>
                    )}
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>

        {!usersQuery.isPending && users.length === 0 && (
          <div className="p-4">
            <EmptyState
              icon={<UsersIcon />}
              title="No accounts match this page"
              description="Try going back a page."
            />
          </div>
        )}
      </div>

      {meta && meta.last_page > 1 && (
        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
          <p>
            Page {meta.current_page} of {meta.last_page} · {meta.total} accounts
          </p>
          <div className="flex items-center gap-2">
            <Button
              variant="outline"
              size="xs"
              disabled={meta.current_page <= 1}
              onClick={() => setPage((current) => current - 1)}
            >
              Previous
            </Button>
            <Button
              variant="outline"
              size="xs"
              disabled={meta.current_page >= meta.last_page}
              onClick={() => setPage((current) => current + 1)}
            >
              Next
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}

export default UsersPage;
