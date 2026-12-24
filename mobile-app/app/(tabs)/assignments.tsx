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
import { ClipboardList } from 'lucide-react-native';
import { apiRequest } from '../../src/api/client';
import { useToast } from '../../src/components/Toast';
import { colors, fontFamily, radius } from '../../src/theme/tokens';

export default function AssignmentsScreen() {
  const toast = useToast();
  const [items, setItems] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(
    async (isRefresh = false) => {
      if (isRefresh) setRefreshing(true);
      try {
        const res = await apiRequest<{ ok: true; assignments: any[] }>('student.php?action=assignments');
        setItems(res.assignments || []);
      } catch (err: any) {
        toast.show(err?.message || 'خطا در دریافت تکالیف.', 'error');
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

  return (
    <SafeAreaView style={styles.safe} edges={['top']}>
      <View style={styles.head}>
        <Text style={styles.pageTitle}>تکالیف من</Text>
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
        {loading ? (
          <View style={styles.center}>
            <ActivityIndicator size="large" color={colors.primary} />
          </View>
        ) : items.length ? (
          items.map((item) => {
            const isSubmitted = !!item.submitted;
            return (
              <View key={item.id} style={styles.card}>
                <View style={styles.rowBetween}>
                  <Text style={styles.title}>{item.title}</Text>
                  <View
                    style={[
                      styles.pill,
                      isSubmitted ? styles.pillOk : styles.pillWait,
                    ]}
                  >
                    <Text style={styles.pillText}>{item.status_label || (isSubmitted ? 'ارسال شده' : 'در انتظار')}</Text>
                  </View>
                </View>

                <Text style={styles.meta}>
                  {item.class_title} · جلسه {item.session_no}
                  {item.due_label ? ` · مهلت: ${item.due_label}` : ''}
                </Text>

                {item.graded ? (
                  <View style={styles.reviewBox}>
                    <Text style={styles.reviewTitle}>
                      نتیجه بررسی استاد: {item.score_label}
                    </Text>
                    {item.feedback ? (
                      <Text style={styles.reviewBody}>{item.feedback}</Text>
                    ) : null}
                  </View>
                ) : null}
              </View>
            );
          })
        ) : (
          <View style={styles.emptyBox}>
            <ClipboardList size={28} color={colors.textMuted} />
            <Text style={styles.emptyText}>هنوز تکلیفی ثبت نشده است.</Text>
          </View>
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
  center: { paddingVertical: 60, alignItems: 'center' },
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
    marginBottom: 6,
  },
  title: {
    flex: 1,
    color: colors.text,
    fontFamily: fontFamily.regular,
    fontSize: 15,
    fontWeight: '700',
    textAlign: 'right',
  },
  pill: { paddingHorizontal: 10, paddingVertical: 4, borderRadius: radius.pill },
  pillOk: { backgroundColor: colors.emeraldSoft },
  pillWait: { backgroundColor: colors.amberSoft },
  pillText: { color: colors.text, fontFamily: fontFamily.regular, fontSize: 11.5 },
  meta: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 12.5,
    textAlign: 'right',
  },
  reviewBox: {
    marginTop: 10,
    paddingTop: 10,
    borderTopWidth: 1,
    borderTopColor: colors.border,
  },
  reviewTitle: {
    color: colors.emerald,
    fontFamily: fontFamily.regular,
    fontSize: 13,
    fontWeight: '700',
    textAlign: 'right',
  },
  reviewBody: {
    color: colors.textSecondary,
    fontFamily: fontFamily.regular,
    fontSize: 12.5,
    textAlign: 'right',
    marginTop: 4,
  },
  emptyBox: {
    marginTop: 48,
    alignItems: 'center',
    gap: 10,
  },
  emptyText: {
    color: colors.textMuted,
    fontFamily: fontFamily.regular,
    fontSize: 14,
  },
});
