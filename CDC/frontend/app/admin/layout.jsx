import AdminShell from "@/components/admin/adminshell";

export default function AdminLayout({
  children,
}) {
  return <AdminShell>{children}</AdminShell>;
}
