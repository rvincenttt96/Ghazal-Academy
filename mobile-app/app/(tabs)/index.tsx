import React, { useCallback, useEffect, useState } from 'react';
import {
  ActivityIndicator,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useRouter } from 'expo-router';
import {
  BookOpen,
  ClipboardList,
  GraduationCap,
  LogOut,
  MessageCircle,
  Sparkles,
} from 'lucide-react-native';
import { apiRequest } from '../../src/api/client';
import { useAuth } from '../../src/context/AuthContext';
import { PressScale } from '../../src/components/PressScale';
import { useToast } from '../../src/components/Toast';
import { colors, fontFamily, radius } from '../../src/theme/tokens';

interface DashboardData {
  stats: {
    active_classes: number;
    unread_messages: number;
    pending_assignments: number;
  };
  classes: Array<{
    id: number;
    title: string;
    schedule: string | null;
    teacher_name: string;
    class_type: string;
    online_link: string | null;
  }>;
  next_book_suggestion: { next_package: string } | null;
}

export default function HomeScreen() {
  const { user, logout } = useAuth();
  const toast = useToast();
  const router = useRouter();
  const [data, setData] = useState<DashboardData | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async (isRefresh = false) => {
    if (isRefresh) setRefreshing(true);
    try {
      const res = await apiRequest<{ ok: true } & DashboardData>('student.php?action=dashboard');
      setData(res);
    } catch (err: any) {
      toast.show(err?.message || 'خطا در دریافت اطلاعات داشبورد.', 'error');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [toast]);

  useEffect(() => {
    load();
  }, [load]);

  const initials = (user?.full_name || user?.username || 'غ').slice(0, 2).toUpperCase();

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <ScrollView
        contentContainerStyle={styles.scroll}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => load(true)}
            tintColor={colors.primary}
            colors={[colors.primary]}
          />
        }
      >
        <View style={styles.header}>
          <View style={styles.userInfo}>
            <View style={styles.avatar}>
              <Text style={styles.avatarText}>{initials}</Text>
            </View>
            <View>
              <Text style={styles.greeting}>سلام، {user?.full_name || 'دانش‌آموز'}</Text>
              <Text style={styles.code}>کد پرونده: {user?.username}</Text>
            </View>
          </View>

          <PressScale
            haptic
            onPress={logout}
            style={styles.logoutBtn}
            accessibilityLabel="خروج از حساب"
          >
            <LogOut size={18} color={colors.textSecondary} />
          </PressScale>
        </View>

        {loading && !data ? (
          <View style={styles.center}>
            <ActivityIndicator size="large" color={colors.primary} />
          </View>
        ) : (
          <>
            {data?.next_book_suggestion?.next_package ? (
              <PressScale
                haptic
                onPress={() => router.push('/(tabs)/finance')}
                style={styles.bookBanner}
              >
                <View style={styles.bookBannerIcon}>
                  <Sparkles size={18} color={colors.emerald} />
                </View>
                <View style={styles.flex}>
                  <Text style={styles.bookBannerTitle}>
                    کتاب ترم بعد ({data.next_book_suggestion.next_package}) آماده سفارش است
                  </Text>
                  <Text style={styles.bookBannerSub}>
                    برای سفارش آنلاین و تحویل در روز اول کلاس لمس کنید
                  </Text>
                </View>
              </PressScale>
            ) : null}

            <View style={styles.kpiRow}>
              <PressScale
                haptic
                onPress={() => router.push('/(tabs)/classes')}
                style={styles.kpiCard}
              >
                <GraduationCap size={20} color={colors.sky} />
                <Text style={styles.kpiNum}>{data?.stats.active_classes ?? 0}</Text>
                <Text style={styles.kpiLabel}>کلاس فعال</Text>
              </PressScale>

              <PressScale
                haptic
                onPress={() => router.push('/(tabs)/assignments')}
                style={styles.kpiCard}
              >
                <ClipboardList size={20} color={colors.amber} />
                <Text style={styles.kpiNum}>{data?.stats.pending_assignments ?? 0}</Text>
                <Text style={styles.kpiLabel}>تکلیف باز</Text>
              </PressScale>

              <PressScale
                haptic
                onPress={() => router.push('/(tabs)/messages')}
                style={styles.kpiCard}
              >
                <MessageCircle size={20} color={colors.primary} />
                <Text style={styles.kpiNum}>{data?.stats.unread_messages ?? 0}</Text>
                <Text style={styles.kpiLabel}>پیام نخوانده</Text>
              </PressScale>
            </View>

            <Text style={styles.sectionTitle}>کلاس‌های ترم جاری</Text>
            {data?.classes?.length ? (
              data.classes.map((cls) => (
                <PressScale
                  key={cls.id}
                  haptic
                  onPress={() => router.push('/(tabs)/classes')}
                  style={styles.classCard}
                >
                  <View style={styles.classTop}>
                    <Text style={styles.classTitle}>{cls.title}</Text>
                    <View
                      style={[
                        styles.badge,
                        cls.class_type === 'online' ? styles.badgeOnline : styles.badgeOffline,
                      ]}
                    >
                      <Text style={styles.badgeText}>
                        {cls.class_type === 'online'
                          ? 'آنلاین'
                          : cls.class_type === 'private'
                          ? 'خصوصی'
                          : 'حضوری'}
                      </Text>
                    </View>
                  </View>
                  <Text style={styles.classMeta}>استاد: {cls.teacher_name}</Text>
                  {cls.schedule ? (
                    <Text style={styles.classMeta}>زمان: {cls.schedule}</Text>
                  ) : null}
                </PressScale>
              ))
            ) : (
              <View style={styles.emptyCard}>
                <BookOpen size={24} color={colors.textMuted} />
                <Text style={styles.emptyText}>کلاس فعالی در این ترم ثبت نشده است.</Text>
              </View>
            )}
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.bg },
  flex: { flex: 1 },
  scroll: { padding: 16, paddingBottom: 28 },
  center: { paddingVertical: 64, alignItems: 'center' },
  header: {
    flexDirection: 'row-reverse',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 20,
  },
  userInfo: {
    flexDirection: 'row-reverse',
    alignItems: 'center',
    gap: 12,
  },
  avatar: {
    width: 46,
    height: 46,
    borderRadius: 15,
    backgroundColor: colors.primarySoft,
    borderWidth: 1,
    borderColor: colors.primaryBorder,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarText: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 15,
    fontWeight: '700',
  },
  greeting: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 16,
    fontWeight: '700',
    textAlign: 'right',
  },
  code: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    fontSize: 12.5,
    textAlign: 'right',
    fontVariant: ['tabular-nums'],
  },
  logoutBtn: {
    width: 44,
    height: 44,
    borderRadius: 13,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    alignItems: 'center',
    justifyContent: 'center',
  },
  bookBanner: {
    flexDirection: 'row-reverse',
    alignItems: 'center',
    gap: 12,
    backgroundColor: colors.emeraldSoft,
    borderWidth: 1,
    borderColor: colors.emeraldBorder,
    borderRadius: radius.lg,
    padding: 14,
    marginBottom: 16,
  },
  bookBannerIcon: {
    width: 38,
    height: 38,
    borderRadius: 12,
    backgroundColor: 'rgba(16, 185, 129, 0.2)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  bookBannerTitle: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 13.5,
    fontWeight: '700',
    textAlign: 'right',
  },
  bookBannerSub: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 12,
    textAlign: 'right',
    marginTop: 2,
  },
  kpiRow: {
    flexDirection: 'row-reverse',
    gap: 10,
    marginBottom: 22,
  },
  kpiCard: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    paddingVertical: 14,
    paddingHorizontal: 10,
    alignItems: 'center',
    gap: 4,
  },
  kpiNum: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 22,
    fontWeight: '700',
    fontVariant: ['tabular-nums'],
  },
  kpiLabel: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    fontSize: 12,
  },
  sectionTitle: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 15.5,
    fontWeight: '700',
    textAlign: 'right',
    marginBottom: 12,
  },
  classCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 16,
    marginBottom: 10,
  },
  classTop: {
    flexDirection: 'row-reverse',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 8,
  },
  classTitle: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 16,
    fontWeight: '700',
  },
  badge: {
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: radius.pill,
  },
  badgeOnline: { backgroundColor: colors.emeraldSoft },
  badgeOffline: { backgroundColor: colors.surfaceElevated },
  badgeText: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 11.5,
  },
  classMeta: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 13,
    textAlign: 'right',
    marginTop: 2,
  },
  emptyCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 28,
    alignItems: 'center',
    gap: 10,
  },
  emptyText: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    fontSize: 13.5,
  },
});
