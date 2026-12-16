import NextAuth, { CredentialsSignin } from "next-auth";
import Credentials from "next-auth/providers/credentials";
import { signedClientIpHeaders } from "@/lib/signedclientip";
import { API_TOKEN_LIFETIME_SECONDS, apiTokenExpired } from "@/lib/sessionlifetime";

const apiBaseUrl = process.env.NEXT_PUBLIC_API_URL?.replace(/\/api$/, "") ?? "http://localhost:8000";

class AdminOnlyError extends CredentialsSignin {
  code = "admin_only";
}

class RecruiterOnlyError extends CredentialsSignin {
  code = "recruiter_only";
}

class StudentOnlyError extends CredentialsSignin {
  code = "student_only";
}

class MentorOnlyError extends CredentialsSignin {
  code = "mentor_only";
}

/**
 * Fields this app adds to the Auth.js session (formerly the types/next-auth.d.ts augmentation).
 * The JWT carries role, isSuperAdmin, companyId, rollNo, accessToken and accessTokenIssuedAt.
 * @typedef {Object} AppSession
 * @property {string} [accessToken] - Laravel Sanctum bearer token
 * @property {Object} user
 * @property {string} user.id
 * @property {"admin" | "company" | "student" | "mentor"} user.role
 * @property {boolean} [user.isSuperAdmin]
 * @property {number | null} [user.companyId]
 * @property {string | null} [user.rollNo]
 * @property {string | null} [user.name]
 * @property {string | null} [user.email]
 * @property {string | null} [user.image]
 */
export const { handlers, signIn, signOut, auth } = NextAuth({
  // Self-hosted (not Vercel): without this, `next start` rejects every request with UntrustedHost.
  trustHost: true,
  session: {
    strategy: "jwt",
    // SEC-015: never longer than the 7-day API token (the default would be 30 days).
    maxAge: API_TOKEN_LIFETIME_SECONDS,
  },
  pages: {
    signIn: "/auth/login",
  },
  providers: [
    Credentials({
      name: "Credentials",
      credentials: {
        email: { label: "Email", type: "email" },
        rollNo: { label: "Roll Number", type: "text" },
        password: { label: "Password", type: "password" },
        loginType: { label: "Login Type", type: "text" },
      },
      async authorize(credentials, request) {
        const response = await fetch(`${apiBaseUrl}/api/auth/login`, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            // SEC-008: the real client IP, signed, so Laravel's login limits and logs are per user, not per server.
            ...(await signedClientIpHeaders(request?.headers)),
            // Phase 3 N4: the browser's own name for the login log (this call is made by the Next.js server).
            ...(request?.headers?.get("user-agent") ? { "X-CDC-Client-User-Agent": request.headers.get("user-agent") } : {}),
          },
          body: JSON.stringify({
            ...(credentials.rollNo
              ? { roll_no: credentials.rollNo }
              : { email: credentials.email }),
            password: credentials.password,
          }),
        });

        if (!response.ok) {
          return null;
        }

        const data = await response.json();
        const user = data?.user;

        if (!user || !data?.token) {
          return null;
        }

        const loginType = credentials?.loginType;
        if (loginType === "admin" && user.role !== "admin") {
          throw new AdminOnlyError();
        }
        if (loginType === "recruiter" && user.role !== "company") {
          throw new RecruiterOnlyError();
        }
        if (loginType === "student" && user.role !== "student") {
          throw new StudentOnlyError();
        }
        if (loginType === "mentor" && user.role !== "mentor") {
          throw new MentorOnlyError();
        }

        return {
          id: String(user.id),
          name: user.name,
          email: user.email,
          role: user.role,
          isSuperAdmin: Boolean(user.is_super_admin),
          companyId: user.company_id,
          rollNo: user.student_profile?.roll_no ?? null,
          accessToken: data.token,
        };
      },
    }),
  ],
  callbacks: {
    async jwt({ token, user }) {
      if (user) {
        token.role = user.role;
        token.isSuperAdmin = user.isSuperAdmin;
        token.companyId = user.companyId;
        token.rollNo = user.rollNo;
        token.accessToken = user.accessToken;
        token.accessTokenIssuedAt = Date.now();
      }

      // SEC-015: the session is rolling, so it would outlive the API token it carries. End it when the token ends.
      if (apiTokenExpired(token.accessTokenIssuedAt)) {
        return null;
      }

      return token;
    },
    async session({ session, token }) {
      if (session.user) {
        session.user.id = token.sub ?? "";
        session.user.role = token.role;
        session.user.isSuperAdmin = Boolean(token.isSuperAdmin);
        session.user.companyId = token.companyId;
        session.user.rollNo = token.rollNo ?? null;
      }

      session.accessToken = token.accessToken;

      return session;
    },
  },
});
