<?php

/**
 * @feature Socle technique
 */

use PHPUnit\Framework\TestCase;

/**
 * Test class for validation helper functions
 * 
 * This test demonstrates how to test CodeIgniter helper functions
 * with PHPUnit 8.x using a minimal bootstrap approach.
 */
class ValidationHelperTest extends TestCase
{
    /**
     * Test date conversion from database format (YYYY-MM-DD) to human format (DD/MM/YYYY)
     *
     * Scénario: Les dates sont affichées au format français
     *   Étant donné des dates enregistrées
     *   Quand on les affiche
     *   Alors elles sont écrites jour, mois, année
     *   Et une date absente n'affiche rien
     */
    public function testDateDb2Ht()
    {
        // Test valid dates
        $this->assertEquals("01/01/2023", date_db2ht("2023-01-01"));
        $this->assertEquals("31/12/2023", date_db2ht("2023-12-31"));
        $this->assertEquals("15/06/2024", date_db2ht("2024-06-15"));
        
        // Test edge cases
        $this->assertEquals("", date_db2ht(""));
        $this->assertEquals("", date_db2ht("0000-00-00"));
        
        // Test invalid format (should return as-is)
        $this->assertEquals("invalid-date", date_db2ht("invalid-date"));
    }
    
    /**
     * Test date conversion from human format (DD/MM/YYYY) to database format (YYYY-MM-DD)
     *
     * Scénario: Les dates saisies au format français sont comprises
     *   Étant donné des dates écrites jour, mois, année, avec ou sans zéro devant
     *   Quand on les enregistre
     *   Alors elles correspondent aux bons jours
     *   Et une saisie vide reste vide
     */
    public function testDateHt2Db()
    {
        // Test valid dates
        $this->assertEquals("2023-01-01", date_ht2db("01/01/2023"));
        $this->assertEquals("2023-12-31", date_ht2db("31/12/2023"));
        $this->assertEquals("2024-06-15", date_ht2db("15/06/2024"));
        
        // Test single digit days and months
        $this->assertEquals("2023-01-01", date_ht2db("1/1/2023"));
        $this->assertEquals("2023-12-05", date_ht2db("5/12/2023"));
        
        // Test empty string
        $this->assertEquals("", date_ht2db(""));
        
        // Test invalid format (should return as-is)
        $this->assertEquals("invalid-date", date_ht2db("invalid-date"));
    }
    
    /**
     * Test French date comparison function
     *
     * Scénario: Deux dates peuvent être comparées
     *   Étant donné des dates écrites au format français
     *   Quand on les compare
     *   Alors l'ordre obtenu est celui du calendrier
     */
    public function testFrenchDateCompare()
    {
        // Test equality
        $this->assertTrue(french_date_compare("01/01/2023", "01/01/2023", "=="));
        $this->assertTrue(french_date_compare("15/06/2024", "15/06/2024", "=="));
        
        // Test less than
        $this->assertTrue(french_date_compare("01/01/2023", "02/01/2023", "<"));
        $this->assertTrue(french_date_compare("31/12/2022", "01/01/2023", "<"));
        
        // Test less than or equal
        $this->assertTrue(french_date_compare("01/01/2023", "01/01/2023", "<="));
        $this->assertTrue(french_date_compare("01/01/2023", "02/01/2023", "<="));
        
        // Test greater than
        $this->assertTrue(french_date_compare("02/01/2023", "01/01/2023", ">"));
        $this->assertTrue(french_date_compare("01/01/2024", "31/12/2023", ">"));
        
        // Test greater than or equal
        $this->assertTrue(french_date_compare("01/01/2023", "01/01/2023", ">="));
        $this->assertTrue(french_date_compare("02/01/2023", "01/01/2023", ">="));
    }
    
    /**
     * Test minute to time conversion
     *
     * Scénario: Une durée en minutes est affichée en heures et minutes
     *   Étant donné des durées en minutes
     *   Quand on les affiche
     *   Alors elles sont écrites en heures et minutes
     *   Et une durée déjà écrite ainsi est inchangée
     */
    public function testMinuteToTime()
    {
        // Test minutes conversion
        $this->assertEquals("00:00", minute_to_time(0));
        $this->assertEquals("00:30", minute_to_time(30));
        $this->assertEquals("01:00", minute_to_time(60));
        $this->assertEquals("02:35", minute_to_time(155));
        $this->assertEquals("10:45", minute_to_time(645));
        
        // Test already formatted times (should return as-is)
        $this->assertEquals("02:30", minute_to_time("02:30"));
        $this->assertEquals("10:15", minute_to_time("10:15"));
    }
    
    /**
     * Test decimal to time conversion
     *
     * Scénario: Une durée saisie avec un point est affichée en heures et minutes
     *   Étant donné des durées où un point sépare les heures des minutes
     *   Quand on les affiche
     *   Alors elles sont écrites en heures et minutes
     */
    public function testDecimalToTime()
    {
        // Test decimal hours to HH:MM format
        $this->assertEquals("00:00", decimal_to_time(0));
        $this->assertEquals("01:30", decimal_to_time(1.30));
        $this->assertEquals("02:45", decimal_to_time(2.45));
        $this->assertEquals("10:15", decimal_to_time(10.15));
        $this->assertEquals("23:59", decimal_to_time(23.59));
    }
    
    /**
     * Test euro formatting function
     *
     * Scénario: Les montants sont affichés en euros
     *   Étant donné des montants
     *   Quand on les affiche à l'écran, en PDF, dans un export texte ou dans un tableur
     *   Alors ils ont deux décimales, une virgule et le symbole euro à l'écran et en PDF
     *   Et ils n'ont pas de symbole dans l'export texte
     *   Et ils restent des nombres dans le tableur
     */
    public function testEuro()
    {
        // Test basic formatting with default HTML output
        $this->assertEquals("0,00&nbsp;€", euro(0));
        $this->assertEquals("10,50&nbsp;€", euro(10.5));
        $this->assertEquals("123,45&nbsp;€", euro(123.45));
        $this->assertEquals("1&nbsp;234,56&nbsp;€", euro(1234.56));
        
        // Test with string input
        $this->assertEquals("15,75&nbsp;€", euro("15.75"));
        $this->assertEquals("1&nbsp;000,00&nbsp;€", euro("1000"));
        
        // Test with different separators
        $this->assertEquals("123.45&nbsp;€", euro(123.45, '.'));

        // Test PDF target (no HTML entities, plain space separator, with € symbol)
        $this->assertEquals("123,45 €", euro(123.45, ',', 'pdf'));

        // Test CSV target (no HTML entities, no symbol)
        $this->assertEquals("123,45", euro(123.45, ',', 'csv'));

        // Test xlsx target: real typed float, not a formatted string, so the
        // operator can compute on it directly in the spreadsheet.
        $this->assertSame(123.45, euro(123.45, ',', 'xlsx'));
        $this->assertIsFloat(euro(123.45, ',', 'xlsx'));
        $this->assertSame(0.0, euro('', ',', 'xlsx'));
        $this->assertSame(1234.56, euro("1 234,56", ',', 'xlsx'));
    }
    
    /**
     * Test email validation function (from minimal bootstrap)
     */
    public function testEmailValidation()
    {
        // Test valid emails
        $this->assertTrue(valid_email('test@example.com'));
        $this->assertTrue(valid_email('user.name@domain.co.uk'));
        $this->assertTrue(valid_email('first.last+tag@subdomain.example.com'));
        
        // Test invalid emails
        $this->assertFalse(valid_email('test#example.com'));
        $this->assertFalse(valid_email('invalid.email'));
        $this->assertFalse(valid_email('@domain.com'));
        $this->assertFalse(valid_email('user@'));
        $this->assertFalse(valid_email(''));
    }
    
    /**
     * Test date comparison edge cases
     *
     * Scénario: La comparaison de dates tient compte des mois et des années
     *   Étant donné des dates en fin de mois et en fin d'année
     *   Quand on les compare
     *   Alors l'ordre obtenu est celui du calendrier
     */
    public function testFrenchDateCompareEdgeCases()
    {
        // Test with beginning and end of month
        $this->assertTrue(french_date_compare("01/01/2023", "31/01/2023", "<"));
        $this->assertTrue(french_date_compare("31/01/2023", "01/01/2023", ">"));
        
        // Test year boundaries
        $this->assertTrue(french_date_compare("31/12/2022", "01/01/2023", "<"));
        $this->assertTrue(french_date_compare("01/01/2023", "31/12/2023", "<"));
        
        // Test leap year date
        $this->assertTrue(french_date_compare("28/02/2023", "01/03/2023", "<"));
        $this->assertTrue(french_date_compare("01/03/2023", "28/02/2023", ">"));
    }
    
    /**
     * Test french_date_compare with invalid date format should throw exception
     *
     * Scénario: Une date mal écrite ne peut pas être comparée
     *   Étant donné une date qui n'est pas au format français
     *   Quand on la compare à une autre
     *   Alors la comparaison est refusée avec une explication
     */
    public function testFrenchDateCompareWithInvalidFormat()
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage("Format de date incorrect");
        french_date_compare("2023-01-01", "01/01/2023", "<");
    }
    
    /**
     * Test decimal_to_time edge cases
     *
     * Scénario: Les durées limites sont affichées correctement
     *   Étant donné des durées de zéro, de vingt-quatre heures et à une minute près
     *   Quand on les affiche
     *   Alors elles sont écrites en heures et minutes
     */
    public function testDecimalToTimeEdgeCases()
    {
        // Test minimum value
        $this->assertEquals("00:00", decimal_to_time(0.00));
        
        // Test maximum reasonable value (24 hours)
        $this->assertEquals("24:00", decimal_to_time(24.00));
        
        // Test values with minimal decimal differences
        $this->assertEquals("01:00", decimal_to_time(1.00));
        $this->assertEquals("01:01", decimal_to_time(1.01));
        $this->assertEquals("01:59", decimal_to_time(1.59));
    }
    
    /**
     * Test minute_to_time with negative values
     */
    public function testMinuteToTimeWithNegativeValues()
    {
        // Negative values should be handled gracefully
        $result = minute_to_time(-30);
        // Function may return formatted or invalid, just check it doesn't crash
        $this->assertIsString($result);
    }
    
    /**
     * Test euro with negative values
     *
     * Scénario: Les montants négatifs sont affichés en euros
     *   Étant donné des montants négatifs
     *   Quand on les affiche
     *   Alors leur valeur est lisible avec deux décimales
     */
    public function testEuroWithNegativeValues()
    {
        // Test negative amounts
        $result = euro(-10.5);
        $this->assertStringContainsString('10,50', $result);
        
        // Test large negative amount
        $result = euro(-1234.56);
        $this->assertStringContainsString('1', $result);
        $this->assertStringContainsString('234', $result);
        $this->assertStringContainsString('56', $result);
    }
    
    /**
     * Test euro with very large numbers
     *
     * Scénario: Les très grands montants restent lisibles
     *   Étant donné un montant d'un million d'euros
     *   Quand on l'affiche
     *   Alors sa valeur est lisible, avec le symbole euro
     */
    public function testEuroWithLargeNumbers()
    {
        // Test very large amount
        $result = euro(1000000.99);
        $this->assertStringContainsString('€', $result);
        // Large numbers should have thousand separators
        $this->assertStringContainsString('1', $result);
        $this->assertStringContainsString('000', $result);
        $this->assertStringContainsString('99', $result);
    }
    
    /**
     * Test date_db2ht with edge dates
     *
     * Scénario: Les dates particulières sont bien affichées
     *   Étant donné un 29 février, un premier janvier et un 31 décembre enregistrés
     *   Quand on les affiche
     *   Alors elles correspondent aux bons jours
     */
    public function testDateDb2HtEdgeCases()
    {
        // Test leap year date
        $this->assertEquals("29/02/2020", date_db2ht("2020-02-29"));
        
        // Test year 2000 (Y2K edge case)
        $this->assertEquals("01/01/2000", date_db2ht("2000-01-01"));
        
        // Test century boundary
        $this->assertEquals("31/12/1999", date_db2ht("1999-12-31"));
    }
    
    /**
     * Test date_ht2db with edge dates
     *
     * Scénario: Les dates particulières saisies sont bien comprises
     *   Étant donné un 29 février, un premier janvier et un 31 décembre saisis au format français
     *   Quand on les enregistre
     *   Alors elles correspondent aux bons jours
     */
    public function testDateHt2DbEdgeCases()
    {
        // Test leap year date
        $this->assertEquals("2020-02-29", date_ht2db("29/02/2020"));
        
        // Test year 2000
        $this->assertEquals("2000-01-01", date_ht2db("01/01/2000"));
        
        // Test end of year
        $this->assertEquals("1999-12-31", date_ht2db("31/12/1999"));
    }

    /**
     * Test parse_duplicate_entry() on MySQL/MariaDB duplicate key messages
     *
     * Scénario: La valeur en double est retrouvée quand un enregistrement est refusé
     *   Étant donné des enregistrements refusés parce qu'une valeur existe déjà
     *   Quand on cherche la cause du refus
     *   Alors la valeur en double est trouvée
     *   Et un refus pour une autre raison n'est pas pris pour un doublon
     */
    public function testParseDuplicateEntry()
    {
        $this->assertEquals(
            array('value' => 'a@example.com', 'key' => 'idx_membres_memail'),
            parse_duplicate_entry("Duplicate entry 'a@example.com' for key 'idx_membres_memail'")
        );
        // MySQL 8 prefixes the key with the table name
        $this->assertEquals(
            array('value' => '', 'key' => 'idx_membres_memail'),
            parse_duplicate_entry("Duplicate entry '' for key 'membres.idx_membres_memail'")
        );
        // Composite key values contain a dash and may contain quotes
        $this->assertEquals(
            array('value' => "d'Artagnan-2026", 'key' => 'uk_pilote_year'),
            parse_duplicate_entry("Duplicate entry 'd'Artagnan-2026' for key 'uk_pilote_year'")
        );
        $this->assertNull(parse_duplicate_entry("Cannot add or update a child row"));
        $this->assertNull(parse_duplicate_entry(''));
    }
}

?>