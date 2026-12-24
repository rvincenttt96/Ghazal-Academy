import React, { useCallback, useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Linking,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import * as Clipboard from 'expo-clipboard';
import { BookOpen, Copy, CreditCard } from 'lucide-react-native';
import { apiRequest } from '../../src/api/client';
import { PressScale } from '../../src/components/PressScale';
import { useToast } from '../../src/components/Toast';
import { colors, fontFamily, radius } from '../../src/theme/tokens';

export default function FinanceScreen() {
  const toast = useToast();
  const [orders, setOrders] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(
    async (isRefresh = false) => {
      if (isRefresh) setRefreshing(true);
      try {
        const res = await apiRequest<{ ok: true; orders: any[] }>('student.php?action=bookstore');
        setOrders(res.orders || []);
      } catch (err: any) {
        toast.show(err?.message || 'خطا در دریافت سفارش‌های کتاب.', 'error');
      } finally {
        setLoading(false);
        setRefreshing(false);
      }
    },
    [toast]
  );

  useEffect(() => {
    load();
  }, [load]);

  const copyPickup = async (code: string) => {
    await Clipboard.setStringAsync(code);
    toast.show('کد تحویل کتاب کپی شد', 'success');
  };

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <View style={styles.head}>
        <Text style={styles.pageTitle}>مالی و کتابفروشی</Text>
      </View>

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
        <View style={styles.quickRow}>
          <PressScale
            haptic
            onPress={() => Linking.openURL('https://panel.ghazalify.com/dashboard/student/tuition.php')}
            style={styles.quickCard}
          >
            <CreditCard size={22} color={colors.emerald} />
            <Text style={styles.quickTitle}>پرداخت شهریه</Text>
            <Text style={styles.quickSub}>درگاه زیبال</Text>
          </PressScale>

          <PressScale
            haptic
            onPress={() => Linking.openURL('https://panel.ghazalify.com/dashboard/student/bookstore.php')}
            style={styles.quickCard}
          >
            <BookOpen size={22} color={colors.amber} />
            <Text style={styles.quickTitle}>سفارش کتاب جدید</Text>
            <Text style={styles.quickSub}>پکیج‌های درسی</Text>
          </PressScale>
        </View>

        <Text style={styles.sectionTitle}>سفارش‌های کتاب من</Text>
        {loading ? (
          <View style={styles.center}>
            <ActivityIndicator size="large" color={colors.primary} />
          </View>
        ) : orders.length ? (
          orders.map((ord, idx) => (
            <View key={ord.tracking_code || idx} style={styles.card}>
              <View style={styles.rowBetween}>
                <Text style={styles.cardTitle}>{ord.title || 'سفارش کتاب'}</Text>
                <Text style={styles.statusTag}>{ord.status_label || ord.status}</Text>
              </View>

              {ord.pickup_code ? (
                <PressScale
                  haptic
                  onPress={() => copyPickup(String(ord.pickup_code))}
                  style={styles.pickupBox}
                >
                  <Text style={styles.pickupLbl}>کد ۵ رقمی تحویل (ارائه به پذیرش):</Text>
                  <View style={styles.pickupRow}>
                    <Copy size={15} color={colors.emerald} />
                    <Text style={styles.pickupCode}>{ord.pickup_code}</Text>
                  </View>
                </PressScale>
              ) : null}

              <Text style={styles.meta}>کد پیگیری: {ord.tracking_code || '—'}</Text>
              <Text style={styles.meta}>جمع پرداختی: {ord.grand_total_label || '—'}</Text>
            </View>
          ))
        ) : (
          <Text style={styles.empty}>هنوز سفارش کتابی ثبت نکرده‌اید.</Text>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.bg },
  head: { paddingHorizontal: 16, paddingTop: 12, paddingBottom: 8 },
  pageTitle: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 18,
    fontWeight: '700',
    textAlign: 'right',
  },
  scroll: { padding: 16, paddingBottom: 28 },
  center: { paddingVertical: 48, alignItems: 'center' },
  quickRow: { flexDirection: 'row-reverse', gap: 10, marginBottom: 20 },
  quickCard: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 16,
    alignItems: 'center',
    gap: 6,
  },
  quickTitle: {
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 14,
    fontWeight: '700',
  },
  quickSub: {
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
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 16,
    marginBottom: 12,
  },
  rowBetween: {
    flexDirection: 'row-reverse',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
    marginBottom: 8,
  },
  cardTitle: {
    flex: 1,
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 15,
    fontWeight: '700',
    textAlign: 'right',
  },
  statusTag: {
    color: colors.emerald,
    backgroundColor: colors.emeraldSoft,
    paddingHorizontal: 10,
    paddingVertical: 3,
    borderRadius: radius.pill,
    fontFamily: fontFamily.regular,
    fontSize: 11.5,
  },
  pickupBox: {
    backgroundColor: colors.bg,
    borderWidth: 1,
    borderColor: colors.emeraldBorder,
    borderRadius: radius.md,
    padding: 12,
    marginVertical: 8,
    alignItems: 'center',
    gap: 6,
  },
  pickupLbl: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 12,
  },
  pickupRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  pickupCode: {
    color: colors.emerald,
    fontFamily: fontFamily.regular,
    fontSize: 22,
    fontWeight: '700',
    letterSpacing: 4,
    fontVariant: ['tabular-nums'],
  },
  meta: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 12.5,
    textAlign: 'right',
    marginTop: 2,
  },
  empty: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    textAlign: 'center',
    marginTop: 32,
    fontSize: 14,
  },
});
