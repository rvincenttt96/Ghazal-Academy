import React, { createContext, useContext, useEffect, useState, useCallback } from 'react';
import { Platform } from 'react-native';
import { apiRequest, getStoredToken, setStoredToken, StudentUser } from '../api/client';

interface AuthContextValue {
  user: StudentUser | null;
  loading: boolean;
  login: (username: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  refreshUser: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<StudentUser | null>(null);
  const [loading, setLoading] = useState(true);

  const refreshUser = useCallback(async () => {
    const token = await getStoredToken();
    if (!token) {
      setUser(null);
      setLoading(false);
      return;
    }
    try {
      const res = await apiRequest<{ ok: true; user: StudentUser }>('auth.php?action=me');
      setUser(res.user);
    } catch {
      await setStoredToken(null);
      setUser(null);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    refreshUser();
  }, [refreshUser]);

  const login = useCallback(async (username: string, password: string) => {
    const res = await apiRequest<{ ok: true; token: string; user: StudentUser }>(
      'auth.php?action=login',
      {
        method: 'POST',
        auth: false,
        body: {
          username: username.trim(),
          password,
          platform: Platform.OS,
          device_name: Platform.OS === 'android' ? 'Android App' : 'Mobile App',
        },
      }
    );
    await setStoredToken(res.token);
    setUser(res.user);
  }, []);

  const logout = useCallback(async () => {
    try {
      await apiRequest('auth.php?action=logout', { method: 'POST' });
    } catch {
      // ignore network error on logout
    }
    await setStoredToken(null);
    setUser(null);
  }, []);

  return (
    <AuthContext.Provider value={{ user, loading, login, logout, refreshUser }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
