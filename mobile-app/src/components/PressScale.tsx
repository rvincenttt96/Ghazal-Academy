import React from 'react';
import { Pressable, PressableProps, StyleProp, ViewStyle } from 'react-native';
import Animated, {
  Easing,
  ReduceMotion,
  useAnimatedStyle,
  useSharedValue,
  withTiming,
} from 'react-native-reanimated';
import * as Haptics from 'expo-haptics';

const EASE_OUT = Easing.bezier(0.23, 1, 0.32, 1);

interface PressScaleProps extends Omit<PressableProps, 'style'> {
  style?: StyleProp<ViewStyle>;
  haptic?: boolean;
  scaleTo?: number;
  children: React.ReactNode;
}

/**
 * Tactile press primitive (animate-expo):
 * - Runs on UI thread via Reanimated worklet
 * - scale(0.97) in 120ms ease-out, respects ReduceMotion.System
 * - Optional light haptic on press-in
 */
export function PressScale({
  style,
  haptic = false,
  scaleTo = 0.97,
  onPressIn,
  onPressOut,
  disabled,
  children,
  ...rest
}: PressScaleProps) {
  const scale = useSharedValue(1);

  const animatedStyle = useAnimatedStyle(() => ({
    transform: [{ scale: scale.get() }],
  }));

  return (
    <Pressable
      disabled={disabled}
      hitSlop={4}
      pressRetentionOffset={12}
      onPressIn={(e) => {
        if (!disabled) {
          scale.set(
            withTiming(scaleTo, {
              duration: 120,
              easing: EASE_OUT,
              reduceMotion: ReduceMotion.System,
            })
          );
          if (haptic) {
            Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light).catch(() => {});
          }
        }
        onPressIn?.(e);
      }}
      onPressOut={(e) => {
        scale.set(
          withTiming(1, {
            duration: 140,
            easing: EASE_OUT,
            reduceMotion: ReduceMotion.System,
          })
        );
        onPressOut?.(e);
      }}
      {...rest}
    >
      <Animated.View style={[style, animatedStyle]}>{children}</Animated.View>
    </Pressable>
  );
}
