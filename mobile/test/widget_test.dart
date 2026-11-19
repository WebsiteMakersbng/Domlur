import 'package:flatx/core/formatters.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('money formatting', () {
    test('uses Indian digit grouping', () {
      expect(money(125000), '₹1,25,000');
      expect(money(9500), '₹9,500');
    });

    test('renders a missing deposit as a tilde', () {
      expect(money(null), '~');
    });
  });

  group('moneyShort', () {
    test('abbreviates thousands and lakhs', () {
      expect(moneyShort(12500), '₹12.5K');
      expect(moneyShort(18000), '₹18K');
      expect(moneyShort(150000), '₹1.5L');
    });
  });

  group('dateLabel', () {
    test('treats a past or missing date as immediate', () {
      expect(dateLabel(null), 'Immediately');
      expect(dateLabel('2020-01-01'), 'Immediately');
    });
  });

  group('labelFor', () {
    test('humanises snake_case enums', () {
      expect(labelFor('semi_furnished'), 'Semi Furnished');
      expect(labelFor('male'), 'Male');
      expect(labelFor(null), '');
    });
  });
}
